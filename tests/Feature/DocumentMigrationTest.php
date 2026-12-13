<?php

namespace Tests\Feature;

use App\Models\CaseModel;
use App\Models\User;
use App\Services\DatabaseBackupService;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class DocumentMigrationTest extends TestCase
{
    #[TestWith([false])]
    #[TestWith([true])]
    public function test_populated_sqlite_upgrade_preserves_cases_and_links_and_creates_verified_backup(bool $explicitPath): void
    {
        $directory = sys_get_temp_dir().DIRECTORY_SEPARATOR.'document-upgrade-test-'.Str::uuid();
        mkdir($directory, 0700, true);
        $path = $directory.'/test.sqlite';
        touch($path);
        $previousConnection = config('database.default');
        config(['database.default' => 'document_upgrade_test', 'database.connections.document_upgrade_test' => [
            'driver' => 'sqlite', 'database' => $path, 'foreign_key_constraints' => true,
        ]]);
        try {
            $paths = collect(glob(database_path('migrations/*.php')))->reject(fn ($file) => str_contains($file, 'extend_case_parties_and_add_case_documents') || str_contains($file, 'remove_location_from_mediation_sessions_table'))->values()->all();
            $this->assertSame(0, Artisan::call('migrate', ['--database' => 'document_upgrade_test', '--path' => $paths, '--realpath' => true, '--force' => true]));
            $db = DB::connection('document_upgrade_test');
            $category = $db->table('case_categories')->insertGetId(['name' => 'Fictional preserved category']);
            $resident = $db->table('residents')->insertGetId(['full_name' => 'Fictional Linked Party', 'address' => 'Fictional Purok']);
            $linked = $db->table('cases')->insertGetId([
                'case_number' => 'TEST-001', 'title' => 'Fictional linked case', 'complainant_id' => $resident,
                'category_id' => $category, 'incident_date' => '2026-01-01', 'complaint_date' => '2026-01-02',
                'incident_location' => 'Test location', 'complaint_description' => 'Preserve exact description',
                'complainant_name' => 'Fictional Linked Party', 'respondent_name' => 'Fictional Manual Respondent',
            ]);
            $db->table('case_parties')->insert(['case_id' => $linked, 'resident_id' => $resident, 'role' => 'complainant', 'is_primary' => true]);
            $db->table('cases')->insert([
                'case_number' => 'TEST-002', 'title' => 'Fictional manual case', 'category_id' => $category,
                'incident_date' => '2026-01-01', 'complaint_date' => '2026-01-02', 'incident_location' => 'Test',
                'complaint_description' => 'Preserve manual case', 'complainant_name' => 'Fictional Name, Jr.',
                'respondent_name' => 'Fictional Second Respondent',
            ]);
            $hearingId = $db->table('mediation_sessions')->insertGetId(['case_id' => $linked, 'title' => 'Preserved hearing', 'scheduled_at' => '2026-01-03 09:00:00', 'location' => 'Historical venue']);
            $before = $db->table('cases')->orderBy('id')->get();
            $user = User::factory()->create(['role' => 'Admin']);
            $usersBefore = $db->table('users')->orderBy('id')->get()->toJson();
            $this->actingAs($user);
            $this->get(route('cases.show', $linked))
                ->assertOk()
                ->assertSee('tab-documents', false);

            if ($explicitPath) {
                config(['database.default' => $previousConnection]);
            }
            $options = ['--no-interaction' => true];
            if ($explicitPath) {
                $options['--database-path'] = $path;
            }
            $this->assertSame(0, Artisan::call('app:upgrade-documents', $options), Artisan::output());
            $this->assertSame($usersBefore, $db->table('users')->orderBy('id')->get()->toJson());
            config(['database.default' => 'document_upgrade_test']);
            foreach (CaseModel::all() as $case) {
                $this->get(route('cases.show', $case))->assertOk()->assertSee('tab-documents', false);
            }
            foreach ($before as $old) {
                $after = $db->table('cases')->find($old->id);
                foreach ((array) $old as $column => $value) {
                    $this->assertSame($value, $after->{$column});
                }
            }
            $this->assertFalse($db->getSchemaBuilder()->hasColumn('mediation_sessions', 'location'));
            $this->assertSame('Preserved hearing', $db->table('mediation_sessions')->find($hearingId)->title);
            $this->assertSame($linked, $db->table('mediation_sessions')->find($hearingId)->case_id);
            $this->assertSame(2, $db->table('cases')->count());
            $this->assertSame(4, $db->table('case_parties')->where('active', true)->count());
            $this->assertSame(1, $db->table('case_parties')->where('resident_id', $resident)->count());
            $this->assertSame(1, $db->table('case_parties')->where('full_name', 'Fictional Name, Jr.')->count());
            $backups = glob($directory.'/maintenance-backups/*.bjmsbak');
            $this->assertCount(1, $backups);
            $backup = app(DatabaseBackupService::class)->verify($backups[0]);
            $this->assertSame('ok', $backup['integrity']);
            $this->assertContains('cases', $backup['table_names']);
            $this->assertNotContains('case_documents', $backup['table_names']);
            $this->assertNotSame("SQLite format 3\0", file_get_contents($backups[0], false, null, 0, 16));
            $this->assertSame([], $db->select('PRAGMA foreign_key_check'));
        } finally {
            DB::purge('document_upgrade');
            DB::purge('document_upgrade_test');
            config(['database.default' => $previousConnection]);
            File::deleteDirectory($directory);
        }
    }

    public function test_upgrade_rejects_a_missing_database_without_creating_it(): void
    {
        $path = sys_get_temp_dir().DIRECTORY_SEPARATOR.'missing-runtime-'.Str::uuid().'.sqlite';

        $this->assertSame(1, Artisan::call('app:upgrade-documents', ['--database-path' => $path, '--no-interaction' => true]));
        $this->assertStringContainsString('must already exist', Artisan::output());
        $this->assertFileDoesNotExist($path);
    }

    public function test_upgrade_rejects_conflicting_database_selection_options(): void
    {
        $this->assertSame(1, Artisan::call('app:upgrade-documents', ['--native' => true, '--database-path' => 'unused.sqlite', '--no-interaction' => true]));
        $this->assertStringContainsString('not both', Artisan::output());
    }
}
