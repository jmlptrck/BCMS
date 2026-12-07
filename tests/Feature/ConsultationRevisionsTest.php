<?php

namespace Tests\Feature;

use App\Models\CaseCategory;
use App\Models\CaseModel;
use App\Models\MediationSession;
use App\Models\User;
use App\Services\ComplaintApproval;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ConsultationRevisionsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->create(['role' => 'Administrator', 'status' => 'Active']));
    }

    private function payload(array $overrides = []): array
    {
        return array_replace([
            'title' => 'Complaint',
            'complainant_name' => 'Maria Santos',
            'respondent_name' => 'Juan Reyes',
            'category_id' => CaseCategory::firstOrCreate(['name' => 'Noise Complaint'])->id,
            'incident_date' => '2025-01-01',
            'complaint_date' => '2025-02-01',
            'incident_location' => 'Barangay hall',
            'complaint_description' => 'Complaint details',
        ], $overrides);
    }

    private function complaint(array $overrides = []): CaseModel
    {
        return CaseModel::create($this->payload(array_replace([
            'case_number' => 'BRJ-2026-'.fake()->unique()->numerify('####'),
        ], $overrides)));
    }

    public function test_manual_registration_editing_and_validation_preserve_history(): void
    {
        $this->post('/cases', $this->payload())->assertSessionHasNoErrors();
        $case = CaseModel::sole();
        $administrator = auth()->user();
        $captain = User::factory()->create(['role' => 'Barangay Captain', 'status' => 'Active']);
        $this->actingAs($captain)->post(route('cases.authentication.complaint', $case), [
            'decision' => 'accept', 'confirmed' => 1, 'checklist' => array_keys(ComplaintApproval::CHECKLIST),
        ])->assertSessionHasNoErrors();
        $this->actingAs($administrator);
        $this->assertNull($case->complainant_id);
        $this->assertDatabaseCount('residents', 0);
        $case->update(['initial_actions' => 'Historical actions']);
        $this->put(route('cases.update', $case), $this->payload(['respondent_name' => 'Corrected Respondent']))->assertSessionHasNoErrors();
        $this->assertSame('Historical actions', $case->fresh()->initial_actions);
        $this->get(route('cases.show', $case))->assertOk()->assertSee('Corrected Respondent')->assertDontSee('Historical actions');
        $this->from('/cases/create')->post('/cases', $this->payload(['complainant_name' => '   ', 'respondent_name' => str_repeat('x', 256)]))
            ->assertSessionHasErrors(['complainant_name', 'respondent_name'])->assertSessionHasInput('title', 'Complaint');
        $this->assertDatabaseCount('cases', 1);
    }

    public function test_dashboard_filters_every_dataset_by_registration_date(): void
    {
        $old = $this->complaint(['status' => 'Closed', 'case_outcome' => 'Settled']);
        $new = $this->complaint(['complaint_date' => now()->format('Y').'-03-01', 'status' => 'Received']);
        foreach ([$old, $new] as $case) {
            $case->mediationSessions()->create(['title' => 'Legacy title', 'scheduled_at' => now()->addDay(), 'location' => 'Hall']);
        }
        $this->get('/dashboard?year=2025')->assertOk()->assertViewHas('totalCaseCount', 1)
            ->assertViewHas('monthlyStats', fn ($counts) => $counts[2] === 1 && array_sum($counts) === 1)
            ->assertViewHas('recentCases', fn ($cases) => $cases->sole()->id === $old->id)
            ->assertViewHas('upcomingHearings', fn ($hearings) => $hearings->sole()->case_id === $old->id)
            ->assertViewHas('categoryStats', fn ($categories) => $categories->sum('cases_count') === 1)
            ->assertDontSee('Case outcomes')
            ->assertDontSee('Top dispute categories')
            ->assertViewMissing('activities')
            ->assertSee('id="activity-trigger"', false);
        $this->get('/dashboard')->assertOk()->assertViewHas('selectedYear', (string) now()->year)->assertViewHas('totalCaseCount', 1);
        $this->get('/dashboard?year=all')->assertOk()->assertViewHas('totalCaseCount', 2);
        $this->get('/dashboard?year=1990')->assertOk()->assertViewHas('totalCaseCount', 0)
            ->assertViewHas('monthlyStats', fn ($counts) => count($counts) === 12 && array_sum($counts) === 0)->assertSee('No cases registered');
        $this->get('/dashboard?year=invalid')->assertSessionHasErrors('year');
    }

    public function test_active_cases_include_outcomes_until_official_closure_and_names_are_searchable(): void
    {
        foreach (['Settled', 'Unresolved', 'Referred', 'Closed'] as $status) {
            $this->complaint(['status' => $status]);
        }
        $this->get('/cases?scope=active')->assertOk()->assertViewHas('cases', fn ($cases) => $cases->total() === 3);
        $this->get('/cases?scope=completed')->assertOk()->assertViewHas('cases', fn ($cases) => $cases->total() === 1);
        $this->get('/cases?scope=all&search=Juan')->assertOk()->assertViewHas('cases', fn ($cases) => $cases->total() === 4);
        $this->get('/cases?search=Maria')->assertOk()->assertViewHas('cases', fn ($cases) => $cases->total() === 4);
    }

    public function test_hearing_title_is_generated_and_calendar_colors_follow_case_status(): void
    {
        $case = $this->complaint();
        $this->post('/hearings', [
            'case_id' => $case->id, 'title' => 'Ignored manual title',
            'scheduled_date' => '2026-12-01', 'scheduled_hour' => 9, 'scheduled_minute' => 0,
            'scheduled_period' => 'AM', 'location' => 'Hall',
        ])->assertSessionHasNoErrors();
        $hearing = MediationSession::sole();
        $this->assertSame('Noise Complaint', $hearing->title);
        $this->assertSame('Scheduled', $case->fresh()->status);
        $case->refresh();
        $case->category->update(['name' => 'Updated Category']);
        $this->assertSame('Updated Category', $hearing->fresh()->title);
        foreach (['Received' => '#64748B', 'Scheduled' => '#2563EB', 'Under Mediation' => '#D97706', 'Settled' => '#16A34A', 'Unresolved' => '#DC2626', 'Referred' => '#9333EA', 'Closed' => '#374151'] as $status => $color) {
            $case->update(['status' => $status]);
            $this->get('/hearings')->assertOk()->assertSee($color, false)
                ->assertViewHas('hearings', fn ($hearings) => $hearings->sole()->case->calendar_color === $color);
        }
        $this->get(route('hearings.show', $hearing))->assertOk()->assertSee('Maria Santos')->assertSee('Juan Reyes');
        $this->assertSame('Scheduled', $hearing->fresh()->status);
    }

    public function test_personnel_without_permission_cannot_change_party_names(): void
    {
        $case = $this->complaint();
        $this->actingAs(User::factory()->create(['role' => 'Lupon Member', 'status' => 'Active']));
        $this->post('/cases', $this->payload())->assertForbidden();
        $this->put(route('cases.update', $case), $this->payload())->assertForbidden();
    }

    public function test_hearing_states_and_rescheduling_do_not_replace_case_processing_status(): void
    {
        $case = $this->complaint();
        $schedule = [
            'case_id' => $case->id,
            'scheduled_date' => '2026-12-01', 'scheduled_hour' => 9, 'scheduled_minute' => 0,
            'scheduled_period' => 'AM', 'location' => 'Hall', 'hearing_type' => 'Mediation',
        ];
        $this->post('/hearings', $schedule)->assertSessionHasNoErrors();
        $hearing = MediationSession::sole();
        $this->assertSame('Noise Complaint', $hearing->title);
        $this->put(route('hearings.update', $hearing), array_replace($schedule, [
            'scheduled_hour' => 10, 'status' => 'Scheduled',
        ]))->assertSessionHasNoErrors();
        $this->assertSame('Rescheduled', $hearing->fresh()->status);
        $this->assertSame('Scheduled', $case->fresh()->status);
        $this->put(route('hearings.update', $hearing), array_replace($schedule, [
            'scheduled_hour' => 10, 'status' => 'Completed',
        ]))->assertSessionHasNoErrors();
        $this->assertSame('Completed', $hearing->fresh()->status);
        $this->assertSame('Scheduled', $case->fresh()->status);
        $this->assertSame('Pending', $case->fresh()->case_outcome);
        $this->post('/hearings', array_replace($schedule, ['scheduled_hour' => 11]))->assertSessionHasNoErrors();
        $this->assertDatabaseCount('mediation_sessions', 2);
    }

    public function test_migration_backfills_legacy_names_and_preserves_resident_links(): void
    {
        $originalConnection = DB::getDefaultConnection();
        config(['database.connections.legacy_consultation' => [
            'driver' => 'sqlite', 'database' => ':memory:', 'foreign_key_constraints' => true,
        ]]);
        DB::setDefaultConnection('legacy_consultation');
        try {
            Schema::create('residents', function (Blueprint $table) {
                $table->id();
                $table->string('full_name');
                $table->string('contact_number')->nullable();
            });
            Schema::create('cases', function (Blueprint $table) {
                $table->id();
                $table->foreignId('complainant_id')->constrained('residents');
                $table->text('initial_actions')->nullable();
            });
            Schema::create('case_respondents', function (Blueprint $table) {
                $table->id();
                $table->foreignId('case_id')->constrained('cases');
                $table->foreignId('resident_id')->constrained('residents');
            });
            DB::table('residents')->insert([
                ['id' => 1, 'full_name' => 'Legacy Complainant', 'contact_number' => '09123456789'],
                ['id' => 2, 'full_name' => 'Legacy Respondent', 'contact_number' => null],
            ]);
            DB::table('cases')->insert(['id' => 1, 'complainant_id' => 1, 'initial_actions' => 'Preserved history']);
            DB::table('case_respondents')->insert(['case_id' => 1, 'resident_id' => 2]);
            $migration = require database_path('migrations/2026_11_25_000001_add_manual_case_party_names.php');
            $migration->up();
            $legacy = DB::table('cases')->find(1);
            $this->assertSame('Legacy Complainant', $legacy->complainant_name);
            $this->assertSame('Legacy Respondent', $legacy->respondent_name);
            $this->assertSame('09123456789', $legacy->complainant_contact);
            $this->assertSame('Preserved history', $legacy->initial_actions);
            $this->assertSame(1, $legacy->complainant_id);
            $this->assertSame(1, DB::table('case_respondents')->count());
            DB::table('cases')->insert(['complainant_id' => null, 'complainant_name' => 'New Name', 'respondent_name' => 'Other Name']);
            $this->assertSame(2, DB::table('cases')->count());
            $this->assertEmpty(DB::select('PRAGMA foreign_key_check'));
        } finally {
            DB::setDefaultConnection($originalConnection);
            DB::purge('legacy_consultation');
        }
    }
}
