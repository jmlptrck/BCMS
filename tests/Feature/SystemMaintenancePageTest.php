<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\DatabaseIntegrityCheckService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Tests\TestCase;

class SystemMaintenancePageTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-06 16:00:00');
        $this->directory = sys_get_temp_dir().DIRECTORY_SEPARATOR.'bjms-maintenance-ui-'.Str::uuid();
        mkdir($this->directory, 0700, true);
        $databasePath = $this->directory.DIRECTORY_SEPARATOR.'test.sqlite';
        touch($databasePath);
        config(['database.default' => 'maintenance_ui_test', 'database.connections.maintenance_ui_test' => [
            'driver' => 'sqlite', 'database' => $databasePath, 'foreign_key_constraints' => true,
        ]]);
        DB::purge();
        Artisan::call('migrate', ['--database' => 'maintenance_ui_test', '--force' => true, '--no-interaction' => true]);
    }

    protected function tearDown(): void
    {
        DB::purge('maintenance_ui_test');
        Carbon::setTestNow();
        if (isset($this->directory) && is_dir($this->directory)) {
            File::deleteDirectory($this->directory);
        }
        parent::tearDown();
    }

    public function test_administrator_can_open_maintenance_and_see_the_active_test_database_path(): void
    {
        $administrator = User::factory()->create([
            'role' => 'Administrator',
            'status' => 'Active',
            'password' => 'test-password',
        ]);

        $this->actingAs($administrator)
            ->get(route('maintenance.index'))
            ->assertOk()
            ->assertSee('System Maintenance')
            ->assertSee($this->directory.DIRECTORY_SEPARATOR.'test.sqlite')
            ->assertSee('Not encrypted (standard SQLite)')
            ->assertSee('Create encrypted backup')
            ->assertSee('Run integrity check')
            ->assertSee('No integrity check has been run yet.');
    }

    public function test_administrator_can_run_a_read_only_integrity_check(): void
    {
        $administrator = User::factory()->create(['role' => 'Administrator', 'status' => 'Active']);

        $this->actingAs($administrator)
            ->post(route('maintenance.integrity-check'))
            ->assertRedirect()
            ->assertSessionHas('success', 'Read-only integrity check completed: Warning.');

        $report = app(DatabaseIntegrityCheckService::class)->latest();
        $this->assertSame('Warning', $report['status']);
        $this->assertSame([
            'Database integrity',
            'Database quick check',
            'Required schema',
            'Foreign key integrity',
            'Case records',
            'Categories and labels',
            'Documents and attachments',
            'LTIA snapshots',
            'Latest backup verification',
        ], collect($report['checks'])->pluck('name')->all());
        $this->assertDatabaseHas('maintenance_activities', ['event' => 'Database integrity check']);
        $this->assertSame(0, DB::table('cases')->count());
        $this->assertFileExists($this->directory.DIRECTORY_SEPARATOR.'maintenance-backups'.DIRECTORY_SEPARATOR.'latest-integrity-report.json');
    }
}
