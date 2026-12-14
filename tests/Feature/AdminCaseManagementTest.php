<?php

namespace Tests\Feature;

use App\Models\AnnualCasePresentation;
use App\Models\CaseCategory;
use App\Models\CaseModel;
use App\Models\User;
use App\Services\AnnualPacketDocuments;
use App\Services\BuildAnnualCasePresentation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class AdminCaseManagementTest extends TestCase
{
    use RefreshDatabase;

    private function record(string $number = 'ADMIN-1'): CaseModel
    {
        $category = CaseCategory::firstOrCreate(['name' => 'Administrative category']);

        return CaseModel::create(['case_number' => $number, 'title' => 'Alice vs. Bob '.$number, 'complainant_name' => 'Alice', 'respondent_name' => 'Bob',
            'category_id' => $category->id, 'complaint_date' => '2026-04-10', 'complaint_description' => 'Confidential description', 'status' => 'Under Mediation']);
    }

    private function administrator(): User
    {
        return User::factory()->create(['role' => 'Administrator', 'status' => 'Active']);
    }

    public function test_management_search_filters_and_ten_record_pagination(): void
    {
        $this->actingAs($this->administrator());
        for ($index = 1; $index <= 12; $index++) {
            $this->record('ADMIN-'.$index);
        }
        $response = $this->get(route('admin.cases.index'))->assertOk()->assertSee('Case Management')->assertSee('Confirm Delete')->assertSee('Reason for deletion');
        $this->assertCount(10, $response->viewData('cases'));
        $this->assertCount(2, $this->get(route('admin.cases.index', ['page' => 2]))->assertOk()->viewData('cases'));
        $this->assertCount(12, CaseModel::all());
        foreach (['Alice', 'Bob', 'Administrative category', 'ADMIN-1'] as $search) {
            $this->get(route('admin.cases.index', ['search' => $search, 'status' => 'Under Mediation']))->assertOk()->assertSee('Alice vs. Bob');
        }
        $this->assertCount(0, $this->get(route('admin.cases.index', ['status' => 'Settled']))->assertOk()->viewData('cases'));
        $this->get(route('admin.cases.index', ['page' => 'invalid']))->assertOk();
    }

    #[TestWith(['Barangay Secretary', 'Active'])]
    #[TestWith(['Lupon Member', 'Active'])]
    #[TestWith(['Administrator', 'Inactive'])]
    public function test_unauthorized_accounts_cannot_view_delete_or_restore(string $role, string $status): void
    {
        $case = $this->record();
        $this->actingAs(User::factory()->create(['role' => $role, 'status' => $status]));
        $this->get(route('admin.cases.index'))->assertForbidden();
        $this->delete(route('admin.cases.destroy', $case), ['reason' => 'Unapproved'])->assertForbidden();
        $case->delete();
        $this->post(route('admin.cases.restore', $case))->assertForbidden();
        $this->assertSoftDeleted($case);
        $this->assertDatabaseCount('case_updates', 0);
        $this->get(route('profile'))->assertOk()->assertDontSee('Manage Cases');
    }

    public function test_guests_cannot_access_management(): void
    {
        $this->get(route('admin.cases.index'))->assertRedirect(route('login'));
    }

    public function test_deletion_requires_a_reason_and_does_not_happen_when_opening_confirmation(): void
    {
        $case = $this->record();
        $this->actingAs($this->administrator())->get(route('admin.cases.index'))->assertOk()->assertSee($case->case_number);
        $this->assertNotSoftDeleted($case);
        foreach (['', '   ', str_repeat('a', 1001)] as $reason) {
            $this->delete(route('admin.cases.destroy', $case), ['reason' => $reason])->assertSessionHasErrors('reason');
        }
        $this->assertNotSoftDeleted($case);
        $this->assertDatabaseCount('case_updates', 0);
    }

    public function test_soft_deletion_and_restoration_preserve_records_snapshots_audits_and_status(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 13));
        $user = $this->administrator();
        $case = $this->record();
        $case->parties()->create(['role' => 'respondent', 'full_name' => 'Bob', 'active' => true]);
        $hearing = $case->mediationSessions()->create(['title' => 'Preserved hearing', 'hearing_type' => 'Mediation', 'scheduled_at' => now()->addDay(), 'status' => 'Scheduled']);
        $case->resolution()->create(['successful_settlement' => false, 'final_resolution' => 'Preserved recorded information']);
        $case->documents()->create(['type' => 'reklamo', 'revision' => 1, 'status' => 'Prepared', 'snapshot' => [], 'html' => '<p>Preserved complaint document</p>']);
        $packet = AnnualCasePresentation::create(['assessment_year' => 2026, 'title' => 'Saved before deletion', 'snapshot' => app(BuildAnnualCasePresentation::class)->forYear(2026), 'prepared_by' => $user->id]);
        $before = $packet->getRawOriginal('snapshot');
        $this->actingAs($user)->get(route('dashboard', ['year' => 'all']))->assertOk()->assertViewHas('totalCaseCount', 1);
        $this->delete(route('admin.cases.destroy', [$case, 'search' => 'Alice', 'page' => 1]), ['reason' => 'Duplicate registration confirmed'])
            ->assertRedirect(route('admin.cases.index', ['search' => 'Alice', 'page' => 1]))->assertSessionHas('success');
        $this->assertSoftDeleted($case);
        $this->delete(route('categories.destroy', $case->category_id))->assertSessionHas('error');
        $this->assertDatabaseHas('cases', ['id' => $case->id]);
        $this->assertSame('Under Mediation', $case->fresh()->status);
        $this->assertCount(0, app(BuildAnnualCasePresentation::class)->forYear(2026)['cases']);
        $this->get(route('cases.index', ['scope' => 'all']))->assertOk()->assertDontSee($case->case_number);
        $this->get(route('hearings.index'))->assertOk()->assertDontSee('Preserved hearing');
        $this->get(route('hearings.show', $hearing))->assertNotFound();
        $this->get(route('dashboard', ['year' => 'all']))->assertOk()->assertViewHas('totalCaseCount', 0);
        $this->get(route('admin.cases.index', ['tab' => 'deleted']))->assertOk()->assertSee('Duplicate registration confirmed')->assertSee($user->name);
        $this->get(route('annual-presentations.show', [$packet, 'print' => 1]))->assertOk()->assertSee($case->case_number);
        $catalog = app(AnnualPacketDocuments::class)->catalog($packet->snapshot['cases'][0]);
        $index = collect($catalog)->search(fn ($document) => $document['type'] === 'reklamo');
        $this->get(route('annual-presentations.documents.show', [$packet, 0, $index]))->assertOk()->assertSee('Preserved complaint document');
        $this->getJson(route('activities.index'))->assertOk()->assertJsonFragment(['description' => 'Case soft-deleted'])->assertDontSee('Duplicate registration confirmed')->assertDontSee('Confidential description');
        $this->delete(route('admin.cases.destroy', $case), ['reason' => 'Repeated'])->assertStatus(409);
        $this->assertDatabaseCount('case_updates', 1);
        $this->post(route('admin.cases.restore', [$case, 'tab' => 'deleted']))->assertRedirect(route('admin.cases.index', ['tab' => 'deleted']));
        $this->assertNotSoftDeleted($case);
        $this->assertSame('ADMIN-1', $case->fresh()->case_number);
        $this->assertSame('Under Mediation', $case->fresh()->status);
        $this->post(route('admin.cases.restore', $case))->assertStatus(409);
        $this->get(route('dashboard', ['year' => 'all']))->assertOk()->assertViewHas('totalCaseCount', 1);
        $this->assertCount(1, app(BuildAnnualCasePresentation::class)->forYear(2026)['cases']);
        $this->assertDatabaseCount('case_documents', 1);
        $this->assertDatabaseCount('case_parties', 1);
        $this->assertDatabaseCount('mediation_sessions', 1);
        $this->assertDatabaseCount('resolutions', 1);
        $this->assertDatabaseCount('case_updates', 2);
        $audit = $case->updates()->where('type', 'case_deleted')->sole();
        $this->assertSame($user->id, $audit->user_id);
        $this->assertSame('Under Mediation', json_decode($audit->message, true)['previous_status']);
        $this->assertSame($before, $packet->fresh()->getRawOriginal('snapshot'));
        $this->assertSame([], DB::select('PRAGMA foreign_key_check'));
    }
}
