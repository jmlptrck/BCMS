<?php

namespace Tests\Feature;

use App\Services\DatabaseBackupService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use PDO;
use Tests\TestCase;

class DatabaseBackupServiceTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        parent::setUp();
        $this->directory = sys_get_temp_dir().DIRECTORY_SEPARATOR.'bjms-backup-test-'.Str::uuid();
        mkdir($this->directory, 0700, true);
        $databasePath = $this->directory.DIRECTORY_SEPARATOR.'test.sqlite';
        config(['database.default' => 'backup_test', 'database.connections.backup_test' => [
            'driver' => 'sqlite', 'database' => $databasePath, 'foreign_key_constraints' => true,
        ]]);
        DB::purge();
        $pdo = new PDO('sqlite:'.$databasePath, options: [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        foreach (['users', 'cases', 'case_parties', 'mediation_sessions', 'resolutions', 'case_updates'] as $table) {
            $columns = $table === 'cases' ? ', marker TEXT' : '';
            $pdo->exec('CREATE TABLE "'.$table.'" (id INTEGER PRIMARY KEY'.$columns.')');
        }
        $pdo->exec('CREATE TABLE migrations (id INTEGER PRIMARY KEY, migration TEXT NOT NULL, batch INTEGER NOT NULL)');
        $pdo->exec("INSERT INTO migrations (migration, batch) VALUES ('2026_01_01_000000_create_core_tables', 1)");
        $pdo->exec('CREATE TABLE maintenance_activities (id INTEGER PRIMARY KEY, user_id INTEGER NULL, event TEXT, description TEXT, created_at TEXT)');
        $pdo->exec("INSERT INTO cases (marker) VALUES ('before')");
    }

    protected function tearDown(): void
    {
        DB::purge('backup_test');
        Carbon::setTestNow();
        if (isset($this->directory) && is_dir($this->directory)) {
            File::deleteDirectory($this->directory);
        }
        parent::tearDown();
    }

    public function test_manual_backup_is_encrypted_and_verifies_with_sqlite_integrity(): void
    {
        $service = app(DatabaseBackupService::class);
        $backup = $service->create();

        $this->assertTrue($backup['encrypted']);
        $this->assertTrue($backup['verified']);
        $this->assertSame('ok', $backup['integrity']);
        $this->assertSame(hash_file('sha256', $backup['path']), $backup['sha256']);
        $this->assertStringEndsWith('.bjmsbak', $backup['filename']);
        $this->assertNotSame("SQLite format 3\0", file_get_contents($backup['path'], false, null, 0, 16));
        $this->assertFileExists($this->directory.DIRECTORY_SEPARATOR.'maintenance-backup-key.dpapi');
        $this->assertSame('ok', $service->verify($backup['path'])['integrity']);
        $this->assertDatabaseHas('maintenance_activities', ['event' => 'Database backup successful']);
    }

    public function test_backup_tampering_fails_authenticated_verification(): void
    {
        $service = app(DatabaseBackupService::class);
        $backup = $service->create();
        file_put_contents($backup['path'], 'x', FILE_APPEND);

        $this->expectException(\RuntimeException::class);
        $service->verify($backup['path']);
    }

    public function test_backup_verification_rejects_a_changed_recorded_checksum(): void
    {
        $service = app(DatabaseBackupService::class);
        $backup = $service->create();

        $this->expectException(\RuntimeException::class);
        $service->verify($backup['path'], str_repeat('0', 64));
    }

    public function test_backups_created_in_the_same_second_never_overwrite_each_other(): void
    {
        Carbon::setTestNow('2026-12-13 12:00:00');
        $service = app(DatabaseBackupService::class);

        $firstBackup = $service->create();
        $secondBackup = $service->create();

        $this->assertNotSame($firstBackup['filename'], $secondBackup['filename']);
        $this->assertFileExists($firstBackup['path']);
        $this->assertFileExists($secondBackup['path']);
        $this->assertSame('ok', $service->verify($firstBackup['path'])['integrity']);
        $this->assertSame('ok', $service->verify($secondBackup['path'])['integrity']);
    }

    public function test_restore_uses_verified_backup_and_preserves_pre_restore_database(): void
    {
        $service = app(DatabaseBackupService::class);
        $backup = $service->create();
        DB::table('cases')->where('id', 1)->update(['marker' => 'after']);

        $result = $service->restore($backup['path'], 99);

        $this->assertSame('ok', $result['integrity']);
        $this->assertSame('before', DB::table('cases')->where('id', 1)->value('marker'));
        $this->assertCount(0, glob($this->directory.DIRECTORY_SEPARATOR.'test.sqlite.pre-restore-*') ?: []);
        $this->assertCount(1, array_filter($service->history(), fn (array $entry): bool => ($entry['type'] ?? '') === 'Pre-restore Safety' && ($entry['encrypted'] ?? false)));
        $this->assertGreaterThanOrEqual(2, count(array_filter($service->history(), fn (array $entry): bool => ($entry['result'] ?? '') === 'Successful')));
    }

    public function test_daily_backup_runs_after_the_configured_time_only_once_per_day(): void
    {
        $service = app(DatabaseBackupService::class);
        Carbon::setTestNow('2026-12-07 16:59:00');
        $service->runScheduled();
        $this->assertCount(0, $service->history());

        Carbon::setTestNow('2026-12-07 17:01:00');
        $service->runScheduled();
        $service->runScheduled();

        $automatic = array_filter($service->history(), fn (array $entry): bool => ($entry['type'] ?? '') === 'Automatic');
        $this->assertCount(1, $automatic);
    }
}
