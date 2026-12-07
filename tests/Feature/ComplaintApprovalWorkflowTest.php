<?php

namespace Tests\Feature;

use App\Models\CaseCategory;
use App\Models\CaseModel;
use App\Models\CaseUpdate;
use App\Models\SystemSetting;
use App\Models\User;
use App\Services\ComplaintApproval;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class ComplaintApprovalWorkflowTest extends TestCase
{
    use RefreshDatabase;

    public function test_active_captain_registration_is_accepted_and_opens_first_mediation_scheduling(): void
    {
        $captain = $this->official('Barangay Captain');
        $secretary = $this->official('Barangay Secretary');
        $case = $this->register($captain, 'Captain-registered complaint');
        $this->assertSame(CaseModel::ACCEPTED, $case->approval_status);
        $this->assertSame('Pending Mediation', $case->status);
        $this->assertSame($captain->id, $case->approval_reviewed_by);
        $this->assertNotNull($case->approval_reviewed_at);
        $this->assertNull($case->approval_checklist);
        $this->assertDatabaseHas('case_updates', [
            'case_id' => $case->id,
            'user_id' => $captain->id,
            'type' => CaseUpdate::COMPLAINT_ACCEPTED,
            'reviewed_through_update_id' => $case->latestReviewableUpdate->id,
        ]);
        $this->assertDatabaseCount('case_notifications', 0);
        $this->assertDatabaseCount('mediation_sessions', 0);

        $pending = $this->register($secretary, 'Secretary-registered complaint');
        $this->assertSame(CaseModel::PENDING_APPROVAL, $pending->approval_status);
        $schedule = route('hearings.create', ['case_id' => $case->id]);
        $this->actingAs($this->official('Barangay Captain'))->get($schedule)->assertForbidden();
        $this->actingAs($captain)->get(route('cases.open', $case))->assertRedirect($schedule);
        $this->get($schedule)->assertOk()->assertSee('Schedule mediation')->assertDontSee($pending->case_number);
        $this->get(route('hearings.create', ['case_id' => $pending->id]))->assertForbidden();
        $hearingData = [
            'case_id' => $case->id, 'scheduled_date' => '2026-12-08', 'scheduled_hour' => 10,
            'scheduled_minute' => 0, 'scheduled_period' => 'AM', 'location' => 'Fictional barangay hall',
        ];
        $this->post(route('hearings.store'), [...$hearingData, 'case_id' => $pending->id])->assertForbidden();
        $this->post(route('hearings.store'), $hearingData)->assertRedirect(route('cases.open', $case));
        $this->assertDatabaseHas('mediation_sessions', ['case_id' => $case->id, 'created_by' => $captain->id]);
        $this->post(route('hearings.store'), [...$hearingData, 'scheduled_hour' => 11])->assertForbidden();
    }

    public function test_inactive_captain_cannot_register_a_complaint(): void
    {
        $captain = User::factory()->create(['role' => 'Barangay Captain', 'status' => 'Inactive']);
        $this->actingAs($captain)->get(route('cases.create'))->assertForbidden();
        $this->post(route('cases.store'))->assertForbidden();
        $this->assertDatabaseCount('cases', 0);
    }

    public function test_registration_review_notification_and_automatic_mediation_scheduling(): void
    {
        $this->travelTo(Carbon::parse('2026-12-07 02:00:00'));
        $captain = $this->official('Barangay Captain');
        $secretary = $this->official('Barangay Secretary');
        $case = $this->register($secretary);
        $receipt = $case->received_at->toDateString();

        $this->assertSame('2026-12-04', $receipt);
        $this->assertSame($secretary->id, $case->created_by);
        $this->assertSame(CaseModel::PENDING_APPROVAL, $case->approval_status);
        $this->get(route('cases.show', $case))->assertOk()
            ->assertSee(CaseModel::AWAITING_APPROVAL_MESSAGE)->assertDontSee('tab-documents', false);

        $this->actingAs($captain)->getJson(route('notifications.feed'))->assertOk()
            ->assertJsonPath('unread', 1);
        $this->get(route('cases.index'))->assertOk()->assertSee('data-unread-case', false);
        $this->get(route('cases.show', $case))->assertOk()->assertSee('KP eligibility review')
            ->assertSee('Urgent review')->assertDontSee('tab-hearings', false);
        $this->get(route('cases.index'))->assertOk()->assertDontSee('data-unread-case', false)
            ->assertSee($case->case_number)->assertSee('Pending Approval');
        $this->assertSame(CaseModel::PENDING_APPROVAL, $case->fresh()->approval_status);
        $this->assertNull($case->fresh()->approval_reviewed_by);
        $this->assertDatabaseHas('case_review_views', ['case_id' => $case->id, 'user_id' => $captain->id]);

        $decision = ['decision' => 'accept', 'checklist' => array_keys(ComplaintApproval::CHECKLIST), 'remarks' => 'Verified residence and venue.'];
        $this->postJson(route('cases.authentication.complaint', $case), $decision)
            ->assertUnprocessable()->assertJsonValidationErrors('confirmed');
        $this->post(route('cases.authentication.complaint', $case), [...$decision, 'confirmed' => '1'])
            ->assertRedirect(route('cases.open', $case));
        $this->postJson(route('cases.authentication.complaint', $case), [...$decision, 'confirmed' => '1'])
            ->assertUnprocessable()->assertJsonValidationErrors('authentication');
        $case->refresh();
        $this->assertSame(CaseModel::ACCEPTED, $case->approval_status);
        $this->assertSame('Pending Mediation', $case->status);
        $this->assertSame($receipt, $case->received_at->toDateString());
        $this->assertSame($captain->id, $case->approval_reviewed_by);
        $this->assertNotNull($case->approval_reviewed_at);
        $this->assertDatabaseCount('mediation_sessions', 0);
        $this->assertSame(1, $case->updates()->where('type', CaseUpdate::COMPLAINT_ACCEPTED)->count());
        $this->assertSame(1, DB::table('case_notifications')->where('event', CaseUpdate::COMPLAINT_ACCEPTED)->count());

        $registration = DB::table('case_notifications')->where('user_id', $captain->id)->first();
        $accepted = DB::table('case_notifications')->where('user_id', $secretary->id)->first();
        $schedule = route('hearings.create', ['case_id' => $case->id]);
        $this->actingAs($secretary)->get(route('cases.index'))->assertSee(route('cases.open', $case));
        $this->get(route('cases.open', $case))->assertRedirect($schedule);
        $this->get($schedule)->assertOk()->assertSee('Schedule mediation')->assertSee('Overview');
        $this->get(route('notifications.index'))->assertOk()->assertSee('Complaint accepted')->assertSee('Verified residence and venue.');
        $this->post(route('notifications.open', $registration->id))->assertNotFound();
        $this->post(route('notifications.open', $accepted->id))->assertRedirect($schedule);
        $this->getJson(route('notifications.feed'))->assertJsonPath('unread', 0);
        $this->getJson(route('activities.index', ['type' => CaseUpdate::COMPLAINT_ACCEPTED]))
            ->assertJsonPath('activities.0.case_url', route('cases.open', $case, absolute: false));
    }

    public function test_rejection_preserves_the_complaint_and_only_allows_authorized_administrative_referral(): void
    {
        $captain = $this->official('Barangay Captain');
        $secretary = $this->official('Barangay Secretary');
        $case = $this->register($secretary);
        $this->actingAs($captain)->postJson(route('cases.authentication.complaint', $case), [
            'decision' => 'reject', 'confirmed' => 1,
        ])->assertUnprocessable()->assertJsonValidationErrors('rejection_reason');
        $this->post(route('cases.authentication.complaint', $case), [
            'decision' => 'reject', 'confirmed' => 1, 'rejection_reason' => 'Venue is outside this barangay.',
            'recommended_action' => 'Refer to the appropriate office.', 'checklist' => ['venue'],
        ])->assertRedirect();

        $case->refresh();
        $this->assertSame(CaseModel::REJECTED, $case->approval_status);
        $this->assertSame('Received', $case->status);
        $this->assertSame('Pending', $case->case_outcome);
        $this->assertDatabaseCount('case_outcomes', 0);
        $this->assertDatabaseCount('mediation_sessions', 0);

        $referralInput = ['receiving_office' => 'Appropriate local office', 'referral_date' => '2026-12-04'];
        $this->actingAs($secretary)->get(route('cases.open', $case))->assertRedirect(route('cases.show', $case));
        $this->get(route('cases.show', $case))->assertOk()
            ->assertSee('Rejection details')->assertSee('Venue is outside this barangay.')
            ->assertSee('Refer to the appropriate office.')->assertSee($captain->name)->assertDontSee('tab-hearings', false);
        $this->post(route('cases.referrals.store', $case), $referralInput)->assertForbidden();
        $this->post(route('cases.certificates.review', $case))->assertForbidden();
        $notice = DB::table('case_notifications')->where('user_id', $secretary->id)->sole();
        $this->post(route('notifications.open', $notice->id))->assertRedirect(route('cases.show', $case));

        $this->actingAs($captain)->post(route('cases.referrals.store', $case), $referralInput)->assertRedirect();
        $referral = $case->referrals()->sole();
        $this->post(route('cases.referrals.complete', [$case, $referral]))->assertRedirect();
        $this->assertSame('Completed', $referral->fresh()->status);
        $this->assertSame('Received', $case->fresh()->status);
    }

    #[TestWith(['Barangay Secretary'])]
    #[TestWith(['Administrator'])]
    public function test_unapproved_case_cannot_be_processed_using_direct_or_bulk_requests(string $role): void
    {
        $case = $this->register($this->official('Barangay Secretary'));
        $this->actingAs($this->official($role));
        foreach (['cases.edit', 'hearings.create', 'resolutions.create'] as $route) {
            $this->get(route($route, $route === 'cases.edit' ? $case : ['case_id' => $case->id]))->assertForbidden();
        }
        foreach (['cases.status', 'cases.assessment.store', 'cases.close', 'cases.archive', 'cases.restore', 'cases.documents.store', 'cases.certificates.review', 'cases.referrals.store', 'cases.authentication.complaint', 'cases.authentication.store'] as $route) {
            $this->post(route($route, $case))->assertForbidden();
        }
        $this->put(route('cases.update', $case))->assertForbidden();
        $this->delete(route('cases.destroy', $case))->assertForbidden();
        $this->post(route('hearings.store'), ['case_id' => $case->id])->assertForbidden();
        $this->post(route('resolutions.store'), ['case_id' => $case->id])->assertForbidden();
        $this->post(route('cases.archive-bulk'), ['case_ids' => [$case->id]])->assertForbidden();
        $labelId = DB::table('labels')->insertGetId(['name' => 'Test label', 'color' => '#800000']);
        $this->post(route('cases.bulk-labels'), ['case_ids' => [$case->id], 'label_ids' => [$labelId], 'action' => 'apply'])->assertForbidden();
        $this->assertSame(CaseModel::PENDING_APPROVAL, $case->fresh()->approval_status);
        $this->assertDatabaseCount('case_labels', 0);
    }

    public function test_unread_queue_order_and_notifications_have_independent_read_states(): void
    {
        $secretary = $this->official('Barangay Secretary');
        $older = $this->register($secretary, 'Earlier registration');
        $newer = $this->register($secretary, 'Later registration');
        $captain = $this->official('Barangay Captain');
        $this->actingAs($captain)->get(route('cases.show', $newer))->assertOk();
        $this->get(route('cases.index'))->assertOk()->assertSeeInOrder([$older->case_number, $newer->case_number]);

        $this->getJson(route('notifications.feed'))->assertJsonPath('unread', 2);
        $entry = DB::table('case_notifications')->where('case_id', $older->id)->sole();
        $this->post(route('notifications.read', $entry->id))->assertRedirect();
        $this->getJson(route('notifications.feed'))->assertJsonPath('unread', 1);
        $this->post(route('notifications.read-all'))->assertRedirect();
        $this->getJson(route('notifications.feed'))->assertJsonPath('unread', 0);
        $this->assertDatabaseCount('case_notifications', 2);
        $this->assertDatabaseMissing('case_review_views', ['case_id' => $older->id, 'user_id' => $captain->id]);
        $this->assertSame(2, CaseModel::where('approval_status', CaseModel::PENDING_APPROVAL)->count());
    }

    public function test_deadline_uses_original_receipt_excludes_configured_closures_and_does_not_decide_the_case(): void
    {
        $case = $this->register($this->official('Barangay Secretary'));
        SystemSetting::create(['key' => 'kp_non_working_days', 'value' => '2026-12-07', 'group' => 'system']);
        $this->travelTo(Carbon::parse('2026-12-09 02:00:00'));
        $this->actingAs($this->official('Barangay Captain'))->get(route('cases.show', $case))
            ->assertSee('Dec 8, 2026')->assertSee('Urgent review');
        $this->assertSame(CaseModel::PENDING_APPROVAL, $case->fresh()->approval_status);
    }

    public function test_processing_follows_saved_hearing_documents_service_and_conciliation(): void
    {
        $this->travelTo(Carbon::parse('2026-12-08 10:00'));
        $captain = $this->official('Barangay Captain');
        $secretary = $this->official('Barangay Secretary');
        $case = $this->register($secretary);
        $this->actingAs($captain)->post(route('cases.authentication.complaint', $case), [
            'decision' => 'accept', 'confirmed' => 1, 'checklist' => array_keys(ComplaintApproval::CHECKLIST),
        ])->assertSessionHasNoErrors();
        $this->actingAs($secretary);
        foreach (['document_official_name' => 'Fictional Official', 'document_official_title' => 'Punong Barangay'] as $key => $value) {
            SystemSetting::updateOrCreate(['key' => $key], ['value' => $value, 'group' => 'system']);
        }
        $hearingData = [
            'case_id' => $case->id, 'scheduled_date' => '2026-12-08', 'scheduled_hour' => 8,
            'scheduled_minute' => 0, 'scheduled_period' => 'AM', 'location' => 'Fictional hall',
        ];
        $this->post(route('hearings.store'), [...$hearingData, 'hearing_type' => 'Mediation'])->assertRedirect(route('cases.open', $case));
        $hearing = $case->mediationSessions()->sole();
        $documents = fn (string $type): string => route('cases.show', [$case, 'document' => $type]).'#tab-documents';
        $partyId = $case->parties()->where('role', 'respondent')->sole()->id;
        $summonsPreparation = route('cases.show', [$case, 'document' => 'summons', 'hearing_id' => $hearing->id, 'party_id' => $partyId]).'#tab-documents';
        $this->get(route('cases.open', $case))->assertRedirect($summonsPreparation);
        $this->get($summonsPreparation)->assertOk()->assertSee('value="'.$partyId.'" selected', false);

        foreach (['notice', 'summons'] as $type) {
            $this->post(route('cases.documents.store', $case), [
                'type' => $type, 'prepared_date' => '2026-12-08', 'hearing_id' => $hearing->id, 'party_id' => $partyId,
            ])->assertRedirect($type === 'summons'
                ? route('cases.documents.show', [$case, $case->documents()->where('type', 'summons')->sole()])
                : route('cases.open', $case));
            $document = $case->documents()->where('type', $type)->sole();
            if ($type === 'summons') {
                $this->get(route('cases.documents.show', [$case, $document]))->assertOk()
                    ->assertSee('Print summons')->assertSee('SUMMONS TO RESPONDENT')->assertSee('Fictional hall');
                $this->get(route('cases.open', $case))->assertRedirect(route('cases.documents.show', [$case, $document]));
            }
            $this->post(route('cases.documents.events', [$case, $document]), [
                'kind' => 'Issued', 'actual_at' => '2026-12-08 08:00:00', 'details' => 'Fictional issuance', 'confirmed' => 1,
            ])->assertRedirect(route('cases.open', $case));
        }

        $summons = $case->documents()->where('type', 'summons')->sole();
        $this->get(route('cases.open', $case))->assertRedirect(route('cases.documents.show', [$case, $summons]).'#record-service');
        $this->post(route('cases.documents.services', [$case, $summons]), [
            'status' => 'Completed', 'attempted_at' => '2026-12-08 08:30:00', 'method' => 'personal', 'officer' => 'Fictional officer',
        ])->assertRedirect(route('cases.open', $case));
        $this->get(route('cases.open', $case))->assertRedirect($documents('return'));
        $this->post(route('cases.documents.store', $case), [
            'type' => 'return', 'prepared_date' => '2026-12-08', 'service_id' => DB::table('summons_services')->sole()->id,
        ])->assertRedirect(route('cases.open', $case));
        $this->get(route('cases.open', $case))->assertRedirect(route('hearings.show', $hearing).'#proceedings');
        $this->assertSame('Scheduled', $hearing->fresh()->status);
        $this->assertSame('Scheduled', $case->fresh()->status);

        foreach (['Under Mediation', 'For Pangkat Constitution'] as $status) {
            $this->patch(route('hearings.status', $hearing), ['status' => $status])->assertRedirect(route('cases.open', $case));
        }
        $this->get(route('cases.open', $case))->assertRedirect(route('hearings.show', [$hearing, 'step' => 'pangkat']).'#proceedings');
        $this->patch(route('hearings.status', $hearing), ['status' => 'Pending Conciliation', 'remarks' => 'Pangkat constituted.'])
            ->assertRedirect(route('cases.open', $case));
        $this->get(route('cases.open', $case))->assertRedirect(route('hearings.create', ['case_id' => $case->id, 'procedure' => 'conciliation']));
        $this->post(route('hearings.store'), [...$hearingData, 'scheduled_hour' => 9, 'hearing_type' => 'Conciliation'])
            ->assertRedirect(route('cases.open', $case));
        $conciliation = $case->mediationSessions()->where('hearing_type', 'Conciliation')->sole();
        $this->patch(route('hearings.status', $conciliation), ['status' => 'Under Conciliation'])->assertRedirect(route('cases.open', $case));
        $this->get(route('cases.open', $case))->assertRedirect(route('hearings.show', $conciliation).'#proceedings');
        $this->post(route('resolutions.store'), [
            'case_id' => $case->id, 'successful_settlement' => 0, 'final_resolution' => 'Proceedings ended without agreement.',
            'settlement_date' => '2026-12-08', 'unresolved_reason' => 'The parties did not reach an agreement.',
        ])->assertRedirect(route('cases.open', $case));
        $secretary->update(['can_manage_certificates' => true]);
        $this->get(route('cases.open', $case))->assertRedirect(route('cases.show', $case).'#tab-referral');
        $this->assertDatabaseCount('case_certificates', 0);
        $this->post(route('cases.certificates.review', $case), ['eligibility_verified' => 1])
            ->assertRedirect(route('cases.certificates.show', [$case, $case->certificates()->sole()]));
        $certificate = $case->certificates()->sole();
        $this->get(route('cases.open', $case))->assertRedirect(route('cases.certificates.show', [$case, $certificate]));
        $this->get(route('cases.certificates.show', [$case, $certificate]))->assertOk()->assertSee('Prepare CFA for printing');
        $this->post(route('cases.certificates.store', $case))->assertRedirect(route('cases.certificates.show', [$case, $certificate]));
        $this->get(route('cases.certificates.show', [$case, $certificate]))->assertOk()->assertSee('Certificate to File Action print preview')
            ->assertSee('Attesting chairperson')->assertSee('DRAFT');
    }

    public function test_settlement_opens_documentation_and_a_closed_case_opens_the_overview(): void
    {
        $captain = $this->official('Barangay Captain');
        $secretary = $this->official('Barangay Secretary');
        $case = $this->register($secretary);
        $this->actingAs($captain)->post(route('cases.authentication.complaint', $case), [
            'decision' => 'accept', 'confirmed' => 1, 'checklist' => array_keys(ComplaintApproval::CHECKLIST),
        ])->assertSessionHasNoErrors();
        $case->update(['status' => 'Under Mediation']);

        $this->actingAs($secretary)->post(route('resolutions.store'), [
            'case_id' => $case->id, 'successful_settlement' => 1, 'final_resolution' => 'The parties agreed to a boundary.',
            'settlement_agreement' => 'A fictional written agreement.', 'settlement_date' => '2026-12-08',
        ])->assertRedirect(route('cases.open', $case));
        $this->get(route('cases.open', $case))->assertRedirect(route('cases.show', [$case, 'document' => 'settlement']).'#tab-documents');

        $case->update(['status' => 'Closed', 'closed_at' => now()]);
        $this->get(route('cases.open', $case))->assertRedirect(route('cases.show', $case));
        $this->get(route('cases.show', $case))->assertOk()->assertSee('Read-Only Mode');
        $this->put(route('cases.update', $case))->assertSessionHasErrors('case');
    }

    private function official(string $role): User
    {
        return User::factory()->create(['role' => $role, 'status' => 'Active']);
    }

    private function register(User $registrar, string $title = 'Fictional neighborhood complaint'): CaseModel
    {
        $category = CaseCategory::firstOrCreate(['name' => 'Fictional neighborhood concerns'], ['is_active' => true]);
        $response = $this->actingAs($registrar)->post(route('cases.store'), [
            'title' => $title,
            'category_id' => $category->id,
            'complainant_name' => 'Fictional first resident',
            'respondent_name' => 'Fictional second resident',
            'incident_date' => '2026-12-03',
            'complaint_date' => '2026-12-04',
            'complaint_description' => 'Fictional narrative for the isolated test database.',
            'requested_relief' => 'A meeting regarding an agreed boundary.',
        ]);
        $case = CaseModel::where('title', $title)->sole();
        $response->assertRedirect(route($registrar->canAuthenticateCases() ? 'cases.open' : 'cases.show', $case))->assertSessionHasNoErrors();

        return $case;
    }
}
