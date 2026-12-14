<?php

namespace Tests\Feature;

use App\Models\AnnualCasePresentation;
use App\Models\CaseCategory;
use App\Models\CaseModel;
use App\Models\Label;
use App\Models\User;
use App\Services\BuildAnnualCasePresentation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TargetedInterfaceImprovementsTest extends TestCase
{
    use RefreshDatabase;

    private function administrator(): User
    {
        return User::factory()->create(['role' => 'Administrator', 'status' => 'Active']);
    }

    private function complaint(User $user, array $attributes = []): CaseModel
    {
        return CaseModel::create(array_replace(['case_number' => CaseModel::generateCaseNumber(), 'title' => 'Juan vs. Pedro', 'complainant_name' => 'Juan', 'respondent_name' => 'Pedro', 'complaint_date' => '2026-02-05', 'complaint_description' => 'Recorded narrative', 'category_id' => CaseCategory::firstOrCreate(['name' => 'Property'], ['is_active' => true])->id, 'created_by' => $user->id], $attributes));
    }

    public function test_month_filters_filing_cohort_charts_categories_and_recent_cases_together(): void
    {
        $user = $this->administrator();
        $february = $this->complaint($user);
        $this->complaint($user, ['complaint_date' => '2026-01-05']);
        $this->complaint($user, ['complaint_date' => '2025-02-05']);
        $deleted = $this->complaint($user);
        $deleted->delete();
        $this->actingAs($user)->get(route('dashboard', ['year' => 2026, 'month' => 2]))->assertOk()
            ->assertViewHas('selectedMonth', 2)->assertViewHas('totalCaseCount', 1)
            ->assertViewHas('monthlyStats', fn ($counts) => $counts === [2 => 1])
            ->assertViewHas('recentCases', fn ($cases) => $cases->sole()->id === $february->id)
            ->assertViewHas('categoryStats', fn ($categories) => $categories->sum('cases_count') === 1)
            ->assertDontSee('Activity during')->assertViewMissing('periodActivities')->assertSee('Current status of cases filed during')
            ->assertSee('All Months')->assertSee('December');
        $this->get(route('dashboard', ['year' => 2026]))->assertOk()->assertViewHas('totalCaseCount', 2)->assertViewHas('monthlyStats', fn ($counts) => count($counts) === 12 && $counts[1] === 1 && $counts[2] === 1);
        $this->get(route('dashboard', ['year' => 'all', 'month' => 2]))->assertOk()->assertViewHas('totalCaseCount', 2);
        $this->get(route('dashboard', ['year' => 2026, 'month' => 3]))->assertOk()->assertViewHas('totalCaseCount', 0)->assertSee('No cases registered for the selected month and year.');
    }

    public function test_monthly_upcoming_hearings_use_scheduled_dates_independently_of_case_filing_dates(): void
    {
        $this->travelTo(now()->setDate(2026, 2, 1)->startOfDay());
        $user = $this->administrator();
        $case = $this->complaint($user, ['complaint_date' => '2025-12-01']);
        $february = $case->mediationSessions()->create(['title' => 'Hearing', 'hearing_type' => 'Conciliation', 'scheduled_at' => '2026-02-20 09:00:00', 'status' => 'Scheduled', 'created_by' => $user->id]);
        $march = $case->mediationSessions()->create(['title' => 'March hearing', 'scheduled_at' => '2026-03-20 09:00:00', 'status' => 'Scheduled', 'created_by' => $user->id]);
        $this->actingAs($user)->get(route('dashboard', ['year' => 2026, 'month' => 2]))->assertOk()
            ->assertViewHas('totalCaseCount', 0)
            ->assertViewMissing('periodActivities')
            ->assertDontSee('Reporting period activity')
            ->assertViewHas('upcomingHearings', fn ($hearings) => $hearings->sole()->id === $february->id);
        $this->get(route('dashboard', ['year' => 2026, 'month' => 3]))->assertOk()
            ->assertViewHas('upcomingHearings', fn ($hearings) => $hearings->sole()->id === $march->id);
    }

    public function test_dashboard_rejects_invalid_months_and_requires_authentication(): void
    {
        $this->get(route('dashboard', ['month' => 2]))->assertRedirect(route('login'));
        $this->actingAs($this->administrator());
        foreach ([0, 13, 'February', [2]] as $month) {
            $this->get(route('dashboard', ['year' => 2026, 'month' => $month]))->assertSessionHasErrors('month');
        }
    }

    public function test_case_filter_options_and_outcomes_include_closed_records_without_misclassifying_ongoing_cases(): void
    {
        $user = $this->administrator();
        $ongoing = $this->complaint($user, ['status' => 'Under Conciliation']);
        $settled = $this->complaint($user, ['status' => 'Closed', 'case_outcome' => 'Settled']);
        $unresolved = $this->complaint($user, ['status' => 'Closed', 'case_outcome' => 'Unresolved']);
        $outcomeOnly = $this->complaint($user);
        $outcomeOnly->outcomes()->create(['reason' => 'Failed proceedings', 'outcome_date' => '2026-02-06', 'recorded_by' => $user->id]);
        $resolvedByRecord = $this->complaint($user);
        $resolvedByRecord->resolution()->create(['final_resolution' => 'Settled', 'successful_settlement' => true, 'settlement_date' => '2026-02-06', 'recorded_by' => $user->id]);
        $deleted = $this->complaint($user);
        $deleted->delete();
        $response = $this->actingAs($user)->get(route('cases.index', ['status' => '']));
        $response->assertOk()->assertViewHas('cases', fn ($cases) => $cases->total() === 5 && $cases->contains('id', $ongoing->id));
        preg_match('/<select[^>]*name="status"[^>]*>(.*?)<\/select>/s', $response->getContent(), $select);
        preg_match_all('/<option[^>]*>(.*?)<\/option>/s', $select[1], $options);
        $this->assertSame(['All Statuses', 'Received', 'Scheduled', 'Under Mediation', 'Pending Mediation', 'Resolved', 'Unresolved'], $options[1]);
        $this->get(route('cases.index', ['status' => 'Resolved']))->assertOk()->assertViewHas('cases', fn ($cases) => $cases->total() === 2 && $cases->contains('id', $settled->id) && $cases->contains('id', $resolvedByRecord->id));
        $this->get(route('cases.index', ['status' => 'Unresolved']))->assertOk()->assertViewHas('cases', fn ($cases) => $cases->total() === 2 && $cases->contains('id', $unresolved->id) && $cases->contains('id', $outcomeOnly->id) && ! $cases->contains('id', $ongoing->id));
        $this->assertSame('Under Conciliation', $ongoing->fresh()->status);
    }

    public function test_case_filter_combines_search_category_labels_and_exact_procedural_statuses(): void
    {
        $user = $this->administrator();
        $label = Label::create(['name' => 'Follow up', 'color' => '#800020', 'created_by' => $user->id]);
        foreach (['Received', 'Scheduled', 'Under Mediation', 'Pending Mediation'] as $status) {
            $case = $this->complaint($user, ['title' => 'Searchable '.$status, 'status' => $status]);
            $case->labels()->attach($label, ['assigned_by' => $user->id]);
            $this->actingAs($user)->get(route('cases.index', ['status' => $status, 'search' => 'Searchable', 'category_id' => $case->category_id, 'label_id' => $label->id]))->assertOk()->assertViewHas('cases', fn ($cases) => $cases->sole()->id === $case->id && $cases->currentPage() === 1);
        }
        $this->get(route('cases.index', ['status' => 'Received', 'search' => 'No matching case']))->assertOk()->assertViewHas('cases', fn ($cases) => $cases->isEmpty());
    }

    public function test_resolution_rows_link_to_case_details_and_preserve_filter_pagination(): void
    {
        $user = $this->administrator();
        for ($i = 1; $i <= 13; $i++) {
            $case = $this->complaint($user, ['title' => 'Resolution '.$i]);
            $case->resolution()->create(['final_resolution' => 'Recorded outcome', 'successful_settlement' => $i !== 13, 'settlement_date' => '2026-02-06', 'recorded_by' => $user->id]);
        }
        $this->actingAs($user)->get(route('resolutions.index', ['search' => 'Resolution', 'page' => 2]))->assertOk()->assertViewHas('resolutions', fn ($records) => $records->count() === 1)->assertSee('data-resolution-case', false)->assertSee('role="link"', false)->assertSee('tabindex="0"', false);
        $this->get(route('resolutions.index', ['outcome' => 'Unresolved']))->assertOk()->assertViewHas('resolutions', fn ($records) => $records->total() === 1)->assertSee(route('cases.show', $case));
        $this->get(route('resolutions.index', ['outcome' => 'Resolved']))->assertOk()->assertViewHas('resolutions', fn ($records) => $records->total() === 12);
        $case->delete();
        $this->get(route('resolutions.index', ['outcome' => 'Unresolved']))->assertOk()->assertViewHas('resolutions', fn ($records) => $records->isEmpty());
        $this->actingAs(User::factory()->create(['role' => 'Administrator', 'status' => 'Inactive']))->get(route('resolutions.index'))->assertForbidden();
    }

    public function test_ltia_badges_use_complete_snapshot_positions_and_removed_cards_do_not_change_snapshot(): void
    {
        $user = $this->administrator();
        for ($i = 1; $i <= 17; $i++) {
            $this->complaint($user, ['incident_location' => 'Historical venue sentinel', 'incident_date' => '2026-02-01']);
        }
        $packet = AnnualCasePresentation::create(['title' => 'Numbered packet', 'assessment_year' => 2026, 'prepared_by' => $user->id, 'snapshot' => app(BuildAnnualCasePresentation::class)->forYear(2026)]);
        $original = $packet->getRawOriginal('snapshot');
        $this->actingAs($user);
        foreach ([[1, 1], [1, 2], [2, 5], [4, 17]] as [$page, $position]) {
            $response = $this->get(route('annual-presentations.show', [$packet, 'page' => $page, 'case_position' => $position]))->assertOk()->assertSee('Latest recorded hearing')->assertDontSee('>Approval</p>', false)->assertDontSee('>Incident location</p>', false);
            preg_match_all('/<span data-packet-case-number[^>]*>([0-9]+)<\/span>/', $response->getContent(), $numbers);
            $this->assertSame([str_pad((string) $position, 2, '0', STR_PAD_LEFT)], $numbers[1]);
        }
        $printed = $this->get(route('annual-presentations.show', [$packet, 'print' => 1, 'page' => 4, 'case_position' => 17]))->assertOk();
        preg_match_all('/<span data-packet-case-number[^>]*>([0-9]+)<\/span>/', $printed->getContent(), $numbers);
        $this->assertSame(array_map(fn ($position) => str_pad((string) $position, 2, '0', STR_PAD_LEFT), range(1, 17)), $numbers[1]);
        $this->assertSame($original, $packet->fresh()->getRawOriginal('snapshot'));
        $this->assertSame('Historical venue sentinel', $packet->snapshot['cases'][0]['incident_location']);
    }
}
