<?php

namespace Tests\Feature;

use App\Models\CaseCategory;
use App\Models\CaseModel;
use App\Models\Resident;
use App\Models\SystemSetting;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use PDO;
use Tests\TestCase;

class CleanDatabaseCommandTest extends TestCase
{
    private string $directory;

    private User $admin;

    private CaseModel $case;

    protected function setUp(): void
    {
        parent::setUp();
        $this->directory = sys_get_temp_dir().DIRECTORY_SEPARATOR.'barangay-clean-test-'.Str::uuid();
        mkdir($this->directory, 0700, true);
        touch($this->directory.'/test.sqlite');
        config(['database.default' => 'cleanup_test', 'database.connections.cleanup_test' => [
            'driver' => 'sqlite', 'database' => $this->directory.'/test.sqlite', 'foreign_key_constraints' => true,
        ]]);
        Artisan::call('migrate', ['--database' => 'cleanup_test', '--force' => true]);
        Storage::fake('cleanup_test_files');
        config(['filesystems.default' => 'cleanup_test_files', 'filesystems.disks.cleanup_test_files.driver' => 'local']);
        $this->admin = User::factory()->create([
            'email' => 'admin@barangay.gov', 'role' => 'Administrator', 'status' => 'Active',
            'password' => Hash::make('Kept-password-123!'), 'can_manage_certificates' => true,
        ]);
        $user = User::factory()->create(['role' => 'Authorized Staff', 'status' => 'Active']);
        $resident = Resident::create(['full_name' => 'Dummy resident', 'address' => 'Test address']);
        $category = CaseCategory::create(['name' => 'Preserved category']);
        SystemSetting::setDefaults();
        $this->case = CaseModel::create([
            'case_number' => 'BRJ-2026-0099', 'title' => 'Dummy complaint',
            'complainant_id' => $resident->id, 'category_id' => $category->id,
            'incident_date' => '2026-01-01', 'complaint_date' => '2026-01-01',
            'incident_location' => 'Test', 'complaint_description' => 'Dummy',
            'supporting_document_path' => 'cases/dummy.txt', 'created_by' => $user->id,
        ]);
        $this->case->respondents()->attach($resident);
        $this->case->parties()->create(['resident_id' => $resident->id, 'role' => 'respondent', 'added_by' => $user->id]);
        $hearing = $this->case->mediationSessions()->create(['title' => 'Dummy', 'scheduled_at' => now(), 'location' => 'Hall']);
        $hearing->members()->attach($user, ['attendance_status' => 'Scheduled', 'role_name' => 'Lupon Member']);
        $this->case->updates()->create(['type' => 'case', 'message' => 'Dummy history', 'user_id' => $user->id]);
        $this->case->assessments()->create(['assessment_result' => 'Accepted for KP Proceedings', 'assessment_date' => '2026-01-01', 'assessed_by' => $user->id, 'supporting_document_path' => 'assessments/dummy.txt']);
        $this->case->resolution()->create(['final_resolution' => 'Dummy resolution', 'settlement_date' => '2026-01-02', 'successful_settlement' => true, 'recorded_by' => $user->id, 'signed_document_path' => 'resolutions/dummy.txt']);
        $this->case->outcomes()->create(['reason' => 'Dummy', 'outcome_date' => '2026-01-02', 'recorded_by' => $user->id]);
        $this->case->referrals()->create(['receiving_office' => 'Test office', 'referral_date' => '2026-01-02', 'recorded_by' => $user->id]);
        $this->case->certificates()->create(['template_snapshot' => 'Dummy', 'rendered_text' => 'Dummy', 'prepared_by' => $user->id]);
        Storage::put('cases/dummy.txt', 'complaint attachment');
        Storage::put('resolutions/dummy.txt', 'resolution attachment');
        Storage::put('assessments/dummy.txt', 'assessment attachment');
        Storage::put('unrelated.txt', 'keep this');
        Storage::put('cases/untracked.pdf', 'keep untracked export');
        // Notifications are optional in this application; exercise them when present.
        Schema::create('notifications', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->text('data');
        });
        DB::table('notifications')->insert(['id' => Str::uuid(), 'data' => 'Dummy notification']);
        DB::table('sessions')->insert(['id' => 'dummy-session', 'user_id' => $user->id, 'payload' => '', 'last_activity' => time()]);
        DB::table('password_reset_tokens')->insert(['email' => $user->email, 'token' => 'dummy']);
        DB::table('jobs')->insert(['queue' => 'default', 'payload' => '{}', 'attempts' => 0, 'available_at' => time(), 'created_at' => time()]);
        DB::table('failed_jobs')->insert(['uuid' => Str::uuid(), 'connection' => 'sqlite', 'queue' => 'default', 'payload' => '{}', 'exception' => 'dummy']);
        DB::table('job_batches')->insert(['id' => Str::uuid(), 'name' => 'Dummy batch', 'total_jobs' => 1, 'pending_jobs' => 1, 'failed_jobs' => 0, 'failed_job_ids' => '[]', 'created_at' => time()]);
    }

    protected function tearDown(): void
    {
        DB::purge('cleanup_test');
        // Only our UUID-named isolated test directory is removed.
        File::deleteDirectory($this->directory);
        parent::tearDown();
    }

    public function test_dry_run_reports_actual_connection_and_changes_nothing(): void
    {
        $before = hash_file('sha256', $this->directory.'/test.sqlite');
        $exit = Artisan::call('app:clean-database', ['--dry-run' => true]);
        $output = Artisan::output();
        $this->assertSame(0, $exit, $output);
        $this->assertStringContainsString(realpath($this->directory.'/test.sqlite'), $output);
        $this->assertStringContainsString('Dry run complete', $output);
        $this->assertSame($before, hash_file('sha256', $this->directory.'/test.sqlite'));
        $this->assertDatabaseCount('cases', 1);
        Storage::assertExists('cases/dummy.txt');
        $this->assertDirectoryDoesNotExist($this->directory.'/cleanup-backups');
    }

    public function test_cleanup_preserves_admin_references_backups_and_empty_screens(): void
    {
        $adminBefore = (array) DB::table('users')->find($this->admin->id);
        $categoriesBefore = DB::table('case_categories')->get()->toJson();
        $settingsBefore = DB::table('system_settings')->get()->toJson();
        $migrationsBefore = DB::table('migrations')->get()->toJson();
        $userSequence = DB::table('sqlite_sequence')->where('name', 'users')->value('seq');
        $this->artisan('app:clean-database')->expectsConfirmation('Back up this database and permanently clear the listed data?', 'yes')->assertSuccessful();
        $this->assertSame($adminBefore, (array) DB::table('users')->sole());
        $this->assertSame($categoriesBefore, DB::table('case_categories')->get()->toJson());
        $this->assertSame($settingsBefore, DB::table('system_settings')->get()->toJson());
        $this->assertSame($migrationsBefore, DB::table('migrations')->get()->toJson());
        foreach (['session_members', 'case_certificates', 'case_referrals', 'case_outcomes', 'case_assessments', 'case_updates', 'resolutions', 'case_parties', 'case_respondents', 'mediation_sessions', 'cases', 'residents', 'notifications', 'sessions', 'password_reset_tokens', 'jobs', 'job_batches', 'failed_jobs'] as $table) {
            $this->assertDatabaseCount($table, 0);
        }
        $this->assertSame($userSequence, DB::table('sqlite_sequence')->where('name', 'users')->value('seq'));
        $this->assertFalse(DB::table('sqlite_sequence')->where('name', 'cases')->exists());
        $this->assertStringEndsWith('-0001', CaseModel::generateCaseNumber());
        $this->assertSame([], DB::select('PRAGMA foreign_key_check'));
        Storage::assertMissing('cases/dummy.txt');
        Storage::assertMissing('resolutions/dummy.txt');
        Storage::assertExists('unrelated.txt');
        Storage::assertExists('cases/untracked.pdf');
        $backups = glob($this->directory.'/cleanup-backups/*/database.sqlite');
        $this->assertCount(1, $backups);
        $backup = new PDO('sqlite:'.$backups[0]);
        $this->assertSame(1, $backup->query('SELECT COUNT(*) FROM cases')->fetchColumn());
        $this->assertSame(2, $backup->query('SELECT COUNT(*) FROM users')->fetchColumn());
        $backup = null;
        $this->assertFileExists(dirname($backups[0]).'/attachments/cases/dummy.txt');
        $this->assertFileExists(dirname($backups[0]).'/manifest.json');
        $this->post('/login', ['email' => 'admin@barangay.gov', 'password' => 'Kept-password-123!'])->assertRedirect(route('dashboard'));
        $this->get('/dashboard')->assertOk()->assertSee('No cases registered')->assertSee('No upcoming hearings.');
        $this->get('/hearings')->assertOk()->assertSee('hearing-calendar-data', false)->assertViewHas('hearings', fn ($hearings) => $hearings->isEmpty());
    }

    public function test_missing_administrator_aborts_before_backup_or_deletion(): void
    {
        DB::table('users')->where('id', $this->admin->id)->update(['email' => 'other@example.test']);
        $this->artisan('app:clean-database')->expectsOutputToContain('original administrator')->assertFailed();
        $this->assertDatabaseCount('cases', 1);
        $this->assertDirectoryDoesNotExist($this->directory.'/cleanup-backups');
    }

    public function test_declining_confirmation_preserves_records_and_files(): void
    {
        $this->artisan('app:clean-database')->expectsConfirmation('Back up this database and permanently clear the listed data?', 'no')->assertFailed();
        $this->assertDatabaseCount('cases', 1);
        $this->assertDirectoryDoesNotExist($this->directory.'/cleanup-backups');
        Storage::assertExists('cases/dummy.txt');
    }

    public function test_database_error_rolls_back_every_table_and_keeps_files(): void
    {
        DB::unprepared("CREATE TRIGGER prevent_cleanup BEFORE DELETE ON users BEGIN SELECT RAISE(ABORT, 'simulated deletion error'); END");
        $this->artisan('app:clean-database')->expectsConfirmation('Back up this database and permanently clear the listed data?', 'yes')->assertFailed();
        $this->assertDatabaseCount('cases', 1);
        $this->assertDatabaseCount('case_updates', 1);
        $this->assertDatabaseCount('users', 2);
        $this->assertSame([], DB::select('PRAGMA foreign_key_check'));
        Storage::assertExists('cases/dummy.txt');
        $this->assertCount(1, glob($this->directory.'/cleanup-backups/*/database.sqlite'));
    }

    public function test_untrusted_document_path_aborts_without_touching_files(): void
    {
        $this->case->update(['supporting_document_path' => '../unrelated.txt']);
        $this->artisan('app:clean-database', ['--dry-run' => true])->expectsOutputToContain('Unsafe attachment')->assertFailed();
        $this->assertDatabaseCount('cases', 1);
        Storage::assertExists('unrelated.txt');
    }

    public function test_populated_unknown_dependents_are_not_cascaded_away(): void
    {
        Schema::create('future_reference', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
        });
        DB::table('future_reference')->insert(['user_id' => $this->admin->id]);
        $this->artisan('app:clean-database', ['--dry-run' => true])->expectsOutputToContain('Unrecognized dependent')->assertFailed();
        $this->assertDatabaseCount('future_reference', 1);
        $this->assertDatabaseCount('cases', 1);
    }

    public function test_noninteractive_execution_cannot_bypass_confirmation(): void
    {
        $this->artisan('app:clean-database', ['--no-interaction' => true])->assertFailed();
        $this->assertDatabaseCount('cases', 1);
        $this->assertDirectoryDoesNotExist($this->directory.'/cleanup-backups');
    }

    public function test_wal_backup_contains_committed_soft_deleted_records(): void
    {
        DB::statement('PRAGMA journal_mode=WAL');
        $this->case->delete();
        $this->artisan('app:clean-database')->expectsConfirmation('Back up this database and permanently clear the listed data?', 'yes')->assertSuccessful();
        $this->assertDatabaseCount('cases', 0);
        $backups = glob($this->directory.'/cleanup-backups/*/database.sqlite');
        $backup = new PDO('sqlite:'.$backups[0]);
        $this->assertSame(1, $backup->query('SELECT COUNT(*) FROM cases WHERE deleted_at IS NOT NULL')->fetchColumn());
        $this->assertSame('ok', $backup->query('PRAGMA integrity_check')->fetchColumn());
        $backup = null;
    }

    public function test_backup_failure_does_not_delete_records(): void
    {
        file_put_contents($this->directory.'/cleanup-backups', 'block directory creation');
        $this->artisan('app:clean-database')->expectsConfirmation('Back up this database and permanently clear the listed data?', 'yes')->assertFailed();
        $this->assertDatabaseCount('cases', 1);
        $this->assertDatabaseCount('users', 2);
        Storage::assertExists('cases/dummy.txt');
    }

    public function test_inactive_administrator_is_rejected_without_modifying_it(): void
    {
        $this->admin->update(['status' => 'Inactive']);
        $this->artisan('app:clean-database', ['--dry-run' => true])->assertFailed();
        $this->assertSame('Inactive', $this->admin->fresh()->status);
        $this->assertDatabaseCount('cases', 1);
    }

    public function test_offline_native_attachment_root_is_explicit_and_isolated(): void
    {
        $root = $this->directory.'/desktop-storage';
        mkdir($root.'/cases', 0700, true);
        file_put_contents($root.'/cases/dummy.txt', 'desktop attachment');
        $this->artisan('app:clean-database', ['--attachment-root' => $root])
            ->expectsConfirmation('Back up this database and permanently clear the listed data?', 'yes')->assertSuccessful();
        $this->assertFileDoesNotExist($root.'/cases/dummy.txt');
        Storage::assertExists('cases/dummy.txt');
        $copies = glob($this->directory.'/cleanup-backups/*/attachments/cases/dummy.txt');
        $this->assertCount(1, $copies);
        $this->assertSame('desktop attachment', file_get_contents($copies[0]));
    }

    public function test_missing_attachment_override_is_not_created_during_dry_run(): void
    {
        $root = $this->directory.'/does-not-exist';
        $this->artisan('app:clean-database', ['--attachment-root' => $root, '--dry-run' => true])->assertFailed();
        $this->assertDirectoryDoesNotExist($root);
        $this->assertDatabaseCount('cases', 1);
    }
}
