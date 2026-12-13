<?php

namespace App\Services;

use App\Models\SystemSetting;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PDO;
use RuntimeException;
use Throwable;

class DatabaseBackupService
{
    private const MAGIC = "BJMSBK1\0";

    private ?string $encryptionKey = null;

    /** @var list<string> */
    private array $protectedBackupPaths = [];

    public function __construct(private readonly WindowsDpapi $dpapi) {}

    /** @return array<string, mixed> */
    public function create(string $type = 'Manual', ?int $userId = null): array
    {
        $databasePath = $this->databasePath();
        $directory = $this->maintenanceRoot().DIRECTORY_SEPARATOR.'maintenance-backups';
        $this->ensureDirectory($directory);
        $safeType = strtolower(trim((string) preg_replace('/[^a-zA-Z0-9]+/', '-', $type), '-'));
        $filename = 'bjms-'.now()->format('Ymd-His').'-'.$safeType.'.bjmsbak';
        $destination = $directory.DIRECTORY_SEPARATOR.$filename;
        $snapshot = $directory.DIRECTORY_SEPARATOR.'.snapshot-'.bin2hex(random_bytes(8)).'.sqlite';
        $lock = $this->lock($directory);

        try {
            while (file_exists($destination)) {
                $filename = 'bjms-'.now()->format('Ymd-His').'-'.$safeType.'-'.bin2hex(random_bytes(4)).'.bjmsbak';
                $destination = $directory.DIRECTORY_SEPARATOR.$filename;
            }
            $this->snapshot($databasePath, $snapshot);
            $this->encrypt($snapshot, $destination);
            $verified = $this->verify($destination);
            $entry = [
                'id' => bin2hex(random_bytes(12)), 'filename' => $filename, 'path' => $destination,
                'created_at' => now()->toIso8601String(), 'type' => $type, 'destination' => 'Local',
                'size' => filesize($destination) ?: 0, 'verified' => true, 'integrity' => $verified['integrity'],
                'sha256' => hash_file('sha256', $destination), 'encrypted' => true, 'result' => 'Successful', 'error' => null, 'user_id' => $userId,
            ];
            $this->appendHistory($entry);

            if (str_starts_with($type, 'Automatic') && now()->dayOfWeek === 0) {
                $weekly = $this->copyEntry($entry, $directory);
                $this->appendHistory($weekly);
                $this->copyExternalIfConfigured($weekly);
            } elseif (str_starts_with($type, 'Automatic') && $this->externalBackupIsDue()) {
                $this->copyExternalIfConfigured($entry);
            } elseif ($type === 'Manual') {
                $this->copyExternalIfConfigured($entry);
            }
            $this->applyRetention($directory);

            return $entry;
        } catch (Throwable $exception) {
            if (is_file($destination)) {
                @unlink($destination);
            }
            $this->appendHistory([
                'id' => bin2hex(random_bytes(12)), 'filename' => $filename, 'path' => null,
                'created_at' => now()->toIso8601String(), 'type' => $type, 'destination' => 'Local',
                'size' => 0, 'verified' => false, 'integrity' => null, 'sha256' => null, 'encrypted' => false,
                'result' => 'Failed', 'error' => mb_substr($exception->getMessage(), 0, 500), 'user_id' => $userId,
            ]);

            throw $exception;
        } finally {
            if (is_file($snapshot)) {
                @unlink($snapshot);
            }
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    /** @return list<array<string, mixed>> */
    public function history(): array
    {
        $path = $this->historyPath();
        if (! is_file($path)) {
            return [];
        }
        $entries = json_decode((string) file_get_contents($path), true);

        return is_array($entries) ? array_reverse($entries) : [];
    }

    /** @return array{integrity:string, tables:int, size:int, table_names:list<string>} */
    public function verify(string $path, ?string $expectedSha256 = null): array
    {
        $this->assertChecksum($path, $expectedSha256);
        $temporary = $this->decrypt($path);

        try {
            return $this->validateDatabase($temporary);
        } finally {
            @unlink($temporary);
        }
    }

    /** @return array{integrity:string, tables:int, size:int, table_names:list<string>} */
    public function restore(string $path, int $userId, ?string $expectedSha256 = null): array
    {
        $this->assertChecksum($path, $expectedSha256);
        $databasePath = $this->databasePath();
        $temporary = $this->decrypt($path);
        $this->protectedBackupPaths[] = $path;
        $preserved = $databasePath.'.pre-restore-'.now()->format('Ymd-His');
        $lock = null;

        try {
            $this->validateDatabase($temporary);
            $this->assertSchemaCompatible($temporary);
            $this->create('Pre-restore Safety', $userId);
            $lock = $this->lock($this->maintenanceRoot().DIRECTORY_SEPARATOR.'maintenance-backups');
            DB::connection()->statement('PRAGMA wal_checkpoint(TRUNCATE)');
            DB::disconnect();

            foreach ([$databasePath.'-wal', $databasePath.'-shm', $databasePath.'-journal'] as $sidecar) {
                if (is_file($sidecar) && ! unlink($sidecar)) {
                    throw new RuntimeException('Could not clear SQLite journal files. Close other BJMS windows and retry.');
                }
            }
            if (! rename($databasePath, $preserved)) {
                throw new RuntimeException('Could not preserve the live database. Close other BJMS windows and retry.');
            }
            if (! rename($temporary, $databasePath)) {
                rename($preserved, $databasePath);
                throw new RuntimeException('Could not install the verified backup; the original database was restored.');
            }

            try {
                $result = $this->validateDatabase($databasePath);
                DB::purge();
                DB::connection()->getPdo();
                $this->appendHistory([
                    'id' => bin2hex(random_bytes(12)), 'filename' => basename($path), 'path' => $path,
                    'created_at' => now()->toIso8601String(), 'type' => 'Restore', 'destination' => 'Local',
                    'size' => filesize($path) ?: 0, 'verified' => true, 'integrity' => $result['integrity'],
                    'sha256' => hash_file('sha256', $path), 'encrypted' => true, 'result' => 'Successful', 'error' => null, 'user_id' => $userId,
                ]);
                @unlink($preserved);

                return $result;
            } catch (Throwable $exception) {
                DB::disconnect();
                @unlink($databasePath);
                if (is_file($preserved)) {
                    rename($preserved, $databasePath);
                }
                DB::purge();
                throw new RuntimeException('Restore validation failed. The previous database was put back. '.$exception->getMessage(), previous: $exception);
            }
        } catch (Throwable $exception) {
            $this->appendHistory([
                'id' => bin2hex(random_bytes(12)), 'filename' => basename($path), 'path' => $path,
                'created_at' => now()->toIso8601String(), 'type' => 'Restore', 'destination' => 'Local',
                'size' => is_file($path) ? filesize($path) : 0, 'verified' => false, 'integrity' => null,
                'encrypted' => true, 'result' => 'Failed', 'error' => mb_substr($exception->getMessage(), 0, 500), 'user_id' => $userId,
            ]);
            throw $exception;
        } finally {
            $this->protectedBackupPaths = array_values(array_diff($this->protectedBackupPaths, [$path]));
            if (is_resource($lock)) {
                flock($lock, LOCK_UN);
                fclose($lock);
            }
            if (is_file($temporary)) {
                @unlink($temporary);
            }
        }
    }

    public function runScheduled(): void
    {
        $time = (string) SystemSetting::value('backup_daily_time', '17:00');
        if (DB::connection()->getDriverName() !== 'sqlite' || ! preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/', $time) || now()->format('H:i') < $time) {
            return;
        }
        $today = now()->toDateString();
        foreach ($this->history() as $entry) {
            if (($entry['result'] ?? '') === 'Successful' && str_starts_with((string) ($entry['type'] ?? ''), 'Automatic') && substr((string) ($entry['created_at'] ?? ''), 0, 10) === $today) {
                return;
            }
        }
        $previous = collect($this->history())->first(fn (array $entry): bool => ($entry['result'] ?? '') === 'Successful' && str_starts_with((string) ($entry['type'] ?? ''), 'Automatic'));
        $type = $previous && substr((string) ($previous['created_at'] ?? ''), 0, 10) < now()->subDay()->toDateString()
            ? 'Automatic (delayed)'
            : 'Automatic';
        $this->create($type);
    }

    public function databasePath(): string
    {
        $connection = DB::connection();
        if ($connection->getDriverName() !== 'sqlite') {
            throw new RuntimeException('Database backup supports SQLite only.');
        }
        $database = collect($connection->select('PRAGMA database_list'))->firstWhere('name', 'main');
        $path = $database?->file;
        if (! is_string($path) || $path === '') {
            throw new RuntimeException('The active SQLite database path could not be verified.');
        }

        return realpath($path) ?: $path;
    }

    public function backupDirectory(): string
    {
        $directory = $this->maintenanceRoot().DIRECTORY_SEPARATOR.'maintenance-backups';
        $this->ensureDirectory($directory);

        return $directory;
    }

    private function assertChecksum(string $path, ?string $expectedSha256): void
    {
        if ($expectedSha256 !== null && $expectedSha256 !== '') {
            $actualSha256 = is_file($path) ? hash_file('sha256', $path) : false;
            if (! is_string($actualSha256) || ! hash_equals($expectedSha256, $actualSha256)) {
                throw new RuntimeException('Backup checksum verification failed. The file may have changed since it was recorded.');
            }
        }
    }

    /** @return array{integrity:string, tables:int, size:int, table_names:list<string>} */
    private function validateDatabase(string $path): array
    {
        $pdo = new PDO('sqlite:'.$path, options: [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $integrity = (string) $pdo->query('PRAGMA integrity_check')->fetchColumn();
        $tables = (int) $pdo->query("SELECT COUNT(*) FROM sqlite_master WHERE type = 'table' AND name NOT LIKE 'sqlite_%'")->fetchColumn();
        $found = $pdo->query("SELECT name FROM sqlite_master WHERE type = 'table'")->fetchAll(PDO::FETCH_COLUMN);
        $required = ['users', 'cases', 'case_parties', 'mediation_sessions', 'resolutions', 'case_updates', 'migrations'];
        if ($integrity !== 'ok' || $tables < 3 || array_diff($required, $found) !== []) {
            throw new RuntimeException('Backup integrity or BJMS schema compatibility check failed.');
        }

        return ['integrity' => $integrity, 'tables' => $tables, 'size' => filesize($path) ?: 0, 'table_names' => $found];
    }

    private function assertSchemaCompatible(string $candidatePath): void
    {
        $active = new PDO('sqlite:'.$this->databasePath(), options: [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $candidate = new PDO('sqlite:'.$candidatePath, options: [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $activeMigrations = $active->query('SELECT migration FROM migrations ORDER BY migration')->fetchAll(PDO::FETCH_COLUMN);
        $candidateMigrations = $candidate->query('SELECT migration FROM migrations ORDER BY migration')->fetchAll(PDO::FETCH_COLUMN);
        $activeTables = $active->query("SELECT name FROM sqlite_master WHERE type = 'table' AND name NOT LIKE 'sqlite_%' ORDER BY name")->fetchAll(PDO::FETCH_COLUMN);
        $candidateTables = $candidate->query("SELECT name FROM sqlite_master WHERE type = 'table' AND name NOT LIKE 'sqlite_%' ORDER BY name")->fetchAll(PDO::FETCH_COLUMN);

        if ($activeMigrations === [] || $activeMigrations !== $candidateMigrations || $activeTables !== $candidateTables) {
            throw new RuntimeException('The backup schema does not match the installed BJMS migrations. Restore it using the matching application version.');
        }
    }

    private function snapshot(string $source, string $target): void
    {
        $pdo = new PDO('sqlite:'.$source, options: [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $pdo->exec('VACUUM INTO '.$pdo->quote($target));
        $pdo = null;
        $this->validateDatabase($target);
    }

    private function encrypt(string $source, string $target): void
    {
        $plain = file_get_contents($source);
        if ($plain === false) {
            throw new RuntimeException('Could not read the SQLite snapshot.');
        }
        $nonce = random_bytes(12);
        $tag = '';
        $cipher = openssl_encrypt($plain, 'aes-256-gcm', $this->key(), OPENSSL_RAW_DATA, $nonce, $tag, self::MAGIC, 16);
        if ($cipher === false || strlen($tag) !== 16) {
            throw new RuntimeException('AES-256-GCM backup encryption failed.');
        }
        $partial = $target.'.part';
        if (file_put_contents($partial, self::MAGIC.$nonce.$tag.$cipher, LOCK_EX) === false || ! rename($partial, $target)) {
            @unlink($partial);
            throw new RuntimeException('Encrypted backup could not be written.');
        }
    }

    private function decrypt(string $path): string
    {
        if (! is_file($path) || ! str_ends_with(mb_strtolower($path), '.bjmsbak')) {
            throw new RuntimeException('Choose an encrypted BJMS backup file.');
        }
        $contents = file_get_contents($path);
        $header = strlen(self::MAGIC) + 28;
        if ($contents === false || strlen($contents) <= $header || substr($contents, 0, strlen(self::MAGIC)) !== self::MAGIC) {
            throw new RuntimeException('Backup file format is invalid.');
        }
        $nonce = substr($contents, strlen(self::MAGIC), 12);
        $tag = substr($contents, strlen(self::MAGIC) + 12, 16);
        $cipher = substr($contents, $header);
        $plain = openssl_decrypt($cipher, 'aes-256-gcm', $this->key(), OPENSSL_RAW_DATA, $nonce, $tag, self::MAGIC);
        if ($plain === false) {
            throw new RuntimeException('Backup authentication failed. It may be damaged or tied to another Windows account.');
        }
        $temporary = tempnam(dirname($this->databasePath()), '.bjms-restore-');
        if ($temporary === false || file_put_contents($temporary, $plain, LOCK_EX) === false) {
            throw new RuntimeException('Could not prepare a temporary database for verification.');
        }

        return $temporary;
    }

    private function key(): string
    {
        if ($this->encryptionKey !== null) {
            return $this->encryptionKey;
        }
        $path = $this->maintenanceRoot().DIRECTORY_SEPARATOR.'maintenance-backup-key.dpapi';
        if (is_file($path)) {
            $protected = base64_decode((string) file_get_contents($path), true);
            if ($protected === false) {
                throw new RuntimeException('The protected backup key file is damaged.');
            }
            $key = $this->dpapi->unprotect($protected);
            if (strlen($key) !== 32) {
                throw new RuntimeException('The protected backup key has an invalid length.');
            }

            return $this->encryptionKey = $key;
        }
        $key = random_bytes(32);
        if (file_put_contents($path, base64_encode($this->dpapi->protect($key)), LOCK_EX) === false) {
            throw new RuntimeException('Could not save the protected backup key.');
        }
        @chmod($path, 0600);

        return $this->encryptionKey = $key;
    }

    /** @param array<string, mixed> $entry
     * @return array<string, mixed>
     */
    private function copyEntry(array $entry, string $directory): array
    {
        $filename = 'bjms-'.now()->format('Ymd-His').'-weekly.bjmsbak';
        $path = $directory.DIRECTORY_SEPARATOR.$filename;
        if (! copy((string) $entry['path'], $path) || ! hash_equals(hash_file('sha256', (string) $entry['path']), hash_file('sha256', $path))) {
            @unlink($path);
            throw new RuntimeException('Weekly backup copy could not be verified.');
        }

        return [...$entry, 'id' => bin2hex(random_bytes(12)), 'filename' => $filename, 'path' => $path, 'type' => 'Weekly', 'created_at' => now()->toIso8601String(), 'size' => filesize($path) ?: 0];
    }

    /** @param array<string, mixed> $entry */
    private function copyExternalIfConfigured(array $entry): void
    {
        $directory = trim((string) SystemSetting::value('backup_external_path', ''));
        if ($directory === '') {
            return;
        }
        $path = rtrim($directory, '\\/').DIRECTORY_SEPARATOR.$entry['filename'];
        $freeSpace = is_dir($directory) ? disk_free_space($directory) : false;
        $ok = $freeSpace !== false && $freeSpace >= (int) $entry['size'] * 2
            && copy((string) $entry['path'], $path)
            && hash_equals(hash_file('sha256', (string) $entry['path']), hash_file('sha256', $path));
        if (! $ok) {
            @unlink($path);
        }
        $this->appendHistory([
            ...$entry, 'id' => bin2hex(random_bytes(12)), 'type' => 'External',
            'destination' => $directory, 'path' => $path, 'verified' => $ok,
            'result' => $ok ? 'Successful' : 'Failed',
            'error' => $ok ? null : 'External drive is disconnected, low on space, or the copied file failed verification.',
        ]);
    }

    private function externalBackupIsDue(): bool
    {
        if (trim((string) SystemSetting::value('backup_external_path', '')) === '') {
            return false;
        }
        $lastExternal = collect($this->history())->first(fn (array $entry): bool => ($entry['destination'] ?? '') !== 'Local' && ($entry['result'] ?? '') === 'Successful');

        return ! $lastExternal || ! isset($lastExternal['created_at']) || Carbon::parse($lastExternal['created_at'])->lt(now()->subDays(7));
    }

    private function applyRetention(string $directory): void
    {
        $history = $this->history();
        $dailyKept = 0;
        $weeklyKept = 0;
        $expiredPaths = [];
        foreach ($history as $entry) {
            $path = (string) ($entry['path'] ?? '');
            if (($entry['destination'] ?? '') !== 'Local' || ($entry['result'] ?? '') !== 'Successful' || ! is_file($path)) {
                continue;
            }
            if (in_array($path, $this->protectedBackupPaths, true)) {
                continue;
            }
            $isWeekly = ($entry['type'] ?? '') === 'Weekly';
            $keep = $isWeekly ? $weeklyKept++ < 4 : $dailyKept++ < 7;
            if (! $keep) {
                if (@unlink($path)) {
                    $expiredPaths[] = $path;
                }
            }
        }
        if ($expiredPaths !== []) {
            $historyPath = $this->historyPath();
            $stored = json_decode((string) file_get_contents($historyPath), true);
            if (is_array($stored)) {
                foreach ($stored as &$entry) {
                    if (in_array($entry['path'] ?? null, $expiredPaths, true) && ($entry['destination'] ?? '') === 'Local') {
                        $entry['result'] = 'Expired';
                        $entry['verified'] = false;
                        $entry['error'] = 'Removed by the configured backup retention policy.';
                    }
                }
                unset($entry);
                file_put_contents($historyPath, json_encode($stored, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR), LOCK_EX);
            }
        }
    }

    private function ensureDirectory(string $directory): void
    {
        if (! is_dir($directory) && ! mkdir($directory, 0700, true) && ! is_dir($directory)) {
            throw new RuntimeException('Could not create the local backup folder.');
        }
        @chmod($directory, 0700);
    }

    private function maintenanceRoot(): string
    {
        $databasePath = $this->databasePath();
        $databaseDirectory = dirname($databasePath);
        $projectRoot = realpath(base_path());

        if ($projectRoot !== false && str_starts_with(mb_strtolower($databasePath), mb_strtolower($projectRoot.DIRECTORY_SEPARATOR))) {
            $root = storage_path('app/private/bjms-maintenance');
        } elseif (mb_strtolower(basename($databaseDirectory)) === 'database') {
            $root = dirname($databaseDirectory).DIRECTORY_SEPARATOR.'maintenance';
        } else {
            $root = $databaseDirectory;
        }

        $this->ensureDirectory($root);

        return $root;
    }

    /** @return resource */
    private function lock(string $directory): mixed
    {
        $handle = fopen($directory.DIRECTORY_SEPARATOR.'.maintenance.lock', 'c+');
        if ($handle === false || ! flock($handle, LOCK_EX | LOCK_NB)) {
            if (is_resource($handle)) {
                fclose($handle);
            }
            throw new RuntimeException('Another backup or restore operation is already running.');
        }

        return $handle;
    }

    private function historyPath(): string
    {
        return $this->maintenanceRoot().DIRECTORY_SEPARATOR.'maintenance-backup-history.json';
    }

    /** @param array<string, mixed> $entry */
    private function appendHistory(array $entry): void
    {
        $path = $this->historyPath();
        $entries = is_file($path) ? json_decode((string) file_get_contents($path), true) : [];
        $entries = is_array($entries) ? $entries : [];
        $entries[] = $entry;
        file_put_contents($path, json_encode(array_slice($entries, -500), JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR), LOCK_EX);
        @chmod($path, 0600);

        if (Schema::hasTable('maintenance_activities')) {
            $event = match ($entry['type'] ?? '') {
                'Restore' => 'Database restored',
                'External' => 'External backup '.strtolower((string) ($entry['result'] ?? 'failed')),
                default => 'Database backup '.strtolower((string) ($entry['result'] ?? 'failed')),
            };
            DB::table('maintenance_activities')->insert([
                'user_id' => $entry['user_id'] ?? null,
                'event' => $event,
                'description' => mb_substr($event.': '.($entry['filename'] ?? 'backup operation'), 0, 500),
                'created_at' => now(),
            ]);
        }
    }
}
