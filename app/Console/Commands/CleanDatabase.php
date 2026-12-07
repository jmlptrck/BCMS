<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Database\Connection;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use PDO;
use RuntimeException;
use Throwable;

class CleanDatabase extends Command
{
    protected $signature = 'app:clean-database
        {--dry-run : Preview only; no backup, database writes or file changes}
        {--attachment-root= : Existing local attachment disk root for an offline NativePHP database}';

    protected $description = 'Back up and clear deployment test transactions, preserving the original administrator and reference data';

    private const ADMIN = 'admin@barangay.gov';

    // Children precede parents; users are deliberately last. No schema is changed.
    private const TABLES = [
        'document_events', 'summons_services', 'case_documents',
        'session_members', 'case_certificates', 'case_referrals', 'case_outcomes',
        'case_assessments', 'case_updates', 'resolutions', 'case_parties',
        'case_respondents', 'mediation_sessions', 'cases', 'residents',
        'notifications', 'jobs', 'job_batches', 'failed_jobs', 'sessions',
        'password_reset_tokens', 'users',
    ];

    private const ATTACHMENTS = [
        'cases' => ['supporting_document_path', 'cases/'],
        'case_assessments' => ['supporting_document_path', 'assessments/'],
        'resolutions' => ['signed_document_path', 'resolutions/'],
    ];

    public function handle(): int
    {
        $pdo = null;
        $locked = false;
        $removedFiles = [];

        try {
            $db = DB::connection();
            if ($db->getDriverName() !== 'sqlite' || $db->transactionLevel() !== 0) {
                throw new RuntimeException('Requires a standalone SQLite connection, outside an existing transaction.');
            }
            $pdo = $db->getPdo();
            $database = collect($db->select('PRAGMA database_list'))->firstWhere('name', 'main');
            $path = $database?->file ? realpath($database->file) : false;
            if (! $path || ! is_file($path)) {
                throw new RuntimeException('The active SQLite database must be an existing file; in-memory databases are not supported.');
            }
            $schema = $db->getSchemaBuilder();
            $tables = array_values(array_filter(self::TABLES, fn ($table) => $schema->hasTable($table)));
            $admin = $this->administrator($db);
            $this->checkForeignKeys($db);
            $this->checkDependents($db, $tables);
            $counts = $this->counts($db, $tables, $admin->id);
            $files = $this->attachments($db);
            $backupDirectory = dirname($path).DIRECTORY_SEPARATOR.'cleanup-backups'.DIRECTORY_SEPARATOR
                .now()->format('Ymd-His').'-'.Str::uuid();

            $this->line('Active SQLite database: '.$path);
            $this->line('Connection: '.$db->getName());
            $this->line('Attachment disk root: '.$this->attachmentDisk()->path(''));
            $this->line('Administrator preserved: '.self::ADMIN.' (ID '.$admin->id.')');
            $this->warn('This clears ALL records in the listed transactional tables and ALL other users; records are not classified by name or date.');
            $this->table(['Table (dependency order)', 'Records to delete'], collect($counts)->map(fn ($count, $table) => [$table, $count])->all());
            $this->line('Verified associated local attachments: '.count($files));
            $this->line('Backup directory: '.$backupDirectory);
            $this->line('Preserved: administrator row/password/permissions, categories, settings, role configuration, reference tables and migrations.');
            $this->line('Untracked exports, unrelated files, caches and logs are not removed.');

            if ($this->option('dry-run')) {
                $this->info('Dry run complete. No cleanup changes or backups were made.');

                return self::SUCCESS;
            }
            if (! $this->input->isInteractive() || ! $this->confirm('Back up this database and permanently clear the listed data?', false)) {
                $this->warn('Cleanup cancelled. No changes made.');

                return self::FAILURE;
            }

            // Reserve the SQLite writer before backup so other writers cannot alter the cohort.
            $pdo->exec('PRAGMA foreign_keys = ON');
            $pdo->exec('BEGIN IMMEDIATE');
            $locked = true;
            if ((array) $this->administrator($db) !== (array) $admin || $this->counts($db, $tables, $admin->id) !== $counts
                || $this->attachments($db) !== $files) {
                throw new RuntimeException('Records changed after the preview. Run the command again and review the new preview.');
            }

            if (! mkdir($backupDirectory, 0700, true)) {
                throw new RuntimeException('Cannot create the backup directory.');
            }
            // VACUUM INTO on a separate reader includes committed WAL data, unlike copying the SQLite file.
            $reader = new PDO('sqlite:'.$path, options: [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
            $backupPath = $backupDirectory.DIRECTORY_SEPARATOR.'database.sqlite';
            $reader->exec('VACUUM INTO '.$reader->quote($backupPath));
            $backup = new PDO('sqlite:'.$backupPath, options: [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
            if ($backup->query('PRAGMA integrity_check')->fetchColumn() !== 'ok') {
                throw new RuntimeException('The database backup failed integrity verification.');
            }
            $backup = $reader = null;
            $this->info('Database backup verified: '.$backupPath);

            $fileBackups = [];
            foreach ($files as $file) {
                $destination = $backupDirectory.DIRECTORY_SEPARATOR.'attachments'.DIRECTORY_SEPARATOR.$file['relative'];
                if (! is_dir(dirname($destination)) && ! mkdir(dirname($destination), 0700, true)) {
                    throw new RuntimeException('Cannot create attachment backup directory.');
                }
                if (! copy($file['absolute'], $destination)
                    || hash_file('sha256', $destination) !== hash_file('sha256', $file['absolute'])) {
                    throw new RuntimeException('Cannot verify attachment backup: '.$file['relative']);
                }
                $fileBackups[] = ['original' => $file['absolute'], 'backup' => $destination];
            }
            $manifest = ['database' => $path, 'tables' => $counts, 'attachments' => $files];
            if (file_put_contents($backupDirectory.DIRECTORY_SEPARATOR.'manifest.json', json_encode($manifest, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR)) === false) {
                throw new RuntimeException('Cannot write the backup manifest.');
            }

            foreach ($tables as $table) {
                $query = $db->table($table);
                if ($table === 'users') {
                    $query->where('id', '!=', $admin->id);
                }
                $query->delete();
                if ($table !== 'users' && $schema->hasTable('sqlite_sequence')) {
                    $db->table('sqlite_sequence')->where('name', $table)->delete();
                }
            }
            if ((array) $this->administrator($db) !== (array) $admin) {
                throw new RuntimeException('Administrator attributes changed; cleanup cannot be committed.');
            }
            foreach ($this->counts($db, $tables, $admin->id) as $table => $remaining) {
                if ($remaining !== 0) {
                    throw new RuntimeException('Unexpected remaining records in '.$table);
                }
            }
            $this->checkForeignKeys($db);
            foreach ($fileBackups as $file) {
                if (! unlink($file['original'])) {
                    throw new RuntimeException('Cannot remove a verified attachment: '.$file['original']);
                }
                $removedFiles[] = $file;
            }
            $pdo->exec('COMMIT');
            $locked = false;
            $this->info('Cleanup complete. Administrator unchanged; foreign keys verified. Case numbering restarts at 0001 for the current year.');
            $this->line('Keep the verified database and attachment backup: '.$backupDirectory);

            return self::SUCCESS;
        } catch (Throwable $exception) {
            if ($locked) {
                $pdo->exec('ROLLBACK');
            }
            foreach ($removedFiles as $file) {
                if (! copy($file['backup'], $file['original'])) {
                    $this->error('Restore this attachment manually from backup: '.$file['backup']);
                }
            }
            $this->error('Cleanup stopped: '.$exception->getMessage());

            return self::FAILURE;
        }
    }

    private function administrator(Connection $db): object
    {
        $admins = $db->table('users')->where('email', self::ADMIN)->get();
        $admin = $admins->count() === 1 ? $admins->first() : null;
        if (! $admin || $admin->role !== 'Administrator' || $admin->status !== 'Active'
            || empty($admin->password) || (password_get_info($admin->password)['algoName'] ?? 'unknown') === 'unknown') {
            throw new RuntimeException('Exactly one active original administrator with a valid password hash is required: '.self::ADMIN);
        }

        return $admin;
    }

    private function counts(Connection $db, array $tables, int $adminId): array
    {
        $counts = [];
        foreach ($tables as $table) {
            $counts[$table] = $db->table($table)->when($table === 'users', fn ($query) => $query->where('id', '!=', $adminId))->count();
        }

        return $counts;
    }

    private function checkForeignKeys(Connection $db): void
    {
        if ($db->select('PRAGMA foreign_key_check') !== []) {
            throw new RuntimeException('Foreign key violations detected. No cleanup will be committed.');
        }
    }

    private function checkDependents(Connection $db, array $cleared): void
    {
        foreach ($db->getSchemaBuilder()->getTableListing(schemaQualified: false) as $table) {
            if (in_array($table, $cleared, true)) {
                continue;
            }
            foreach ($db->getSchemaBuilder()->getForeignKeys($table) as $key) {
                if (in_array($key['foreign_table'], $cleared, true) && $db->table($table)->exists()) {
                    throw new RuntimeException('Unrecognized dependent reference data in '.$table.'. Review its relationships before cleanup.');
                }
            }
        }
    }

    private function attachments(Connection $db): array
    {
        $storage = $this->attachmentDisk();
        $root = realpath($storage->path(''));
        $files = [];
        if ($db->getSchemaBuilder()->hasTable('document_events')) {
            foreach ($db->table('document_events')->where('kind', 'Attachment')->pluck('details') as $details) {
                $scan = json_decode($details, true, flags: JSON_THROW_ON_ERROR);
                $relative = $scan['path'] ?? null;
                if (! is_string($relative) || ! str_starts_with($relative, 'case-documents/') || str_contains($relative, '..') || str_contains($relative, '\\') || str_contains($relative, ':')) {
                    throw new RuntimeException('Unsafe document scan association; review before cleanup.');
                }
                $absolute = realpath($storage->path($relative));
                if ($absolute === false) {
                    continue;
                }
                if (! $root || ! str_starts_with($absolute, $root.DIRECTORY_SEPARATOR)) {
                    throw new RuntimeException('Document scan is outside the attachment disk.');
                }
                $files[$relative] = ['relative' => $relative, 'absolute' => $absolute];
            }
        }
        foreach (self::ATTACHMENTS as $table => [$column, $prefix]) {
            foreach ($db->table($table)->whereNotNull($column)->pluck($column) as $relative) {
                if (! is_string($relative) || ! str_starts_with($relative, $prefix)
                    || str_contains($relative, '..') || str_contains($relative, '\\') || str_contains($relative, ':')) {
                    throw new RuntimeException('Unsafe attachment association in '.$table.'; review before cleanup.');
                }
                $absolute = realpath($storage->path($relative));
                if ($absolute === false) {
                    continue; // Previously removed attachments do not justify deleting unrelated files.
                }
                if (! $root || ! str_starts_with($absolute, $root.DIRECTORY_SEPARATOR) || ! is_file($absolute)
                    || is_link($storage->path($relative))) {
                    throw new RuntimeException('Attachment resolves outside the local storage root or is not a regular file.');
                }
                $files[$relative] = ['relative' => $relative, 'absolute' => $absolute];
            }
        }
        ksort($files);

        return array_values($files);
    }

    private function attachmentDisk(): FilesystemAdapter
    {
        if ($override = $this->option('attachment-root')) {
            $root = realpath($override);
            if (! $root || ! is_dir($root)) {
                throw new RuntimeException('The explicit attachment root must be an existing local directory.');
            }

            return Storage::build(['driver' => 'local', 'root' => $root]);
        }
        $disk = config('filesystems.default');
        if (config('filesystems.disks.'.$disk.'.driver') !== 'local') {
            throw new RuntimeException('Attachment cleanup requires the configured local filesystem disk.');
        }

        return Storage::disk($disk);
    }
}
