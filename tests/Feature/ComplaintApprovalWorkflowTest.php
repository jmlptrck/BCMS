<?php

namespace Tests\Feature;

use App\Models\CaseCategory;
use App\Models\CaseModel;
use App\Models\SystemSetting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ComplaintApprovalWorkflowTest extends TestCase
{
    use RefreshDatabase;

    public function test_secretary_registration_can_proceed_without_a_captain_approval_step(): void
    {
        $secretary = $this->official('Barangay Secretary');
        $case = $this->register($secretary);
        $this->assertNull($case->approval_status);
        $this->assertSame('Received', $case->status);
        $this->assertTrue($case->permitsCaseProcessing());
        $this->assertDatabaseCount('case_notifications', 0);
        $schedule = route('hearings.create', ['case_id' => $case->id]);
        $this->actingAs($secretary)->get(route('cases.open', $case))->assertRedirect($schedule);
        $this->get($schedule)->assertOk()->assertSee('Schedule mediation')->assertSee($case->case_number);
        $hearingData = [
            'case_id' => $case->id, 'scheduled_date' => '2026-12-08', 'scheduled_hour' => 10,
            'scheduled_minute' => 0, 'scheduled_period' => 'AM',
        ];
        $this->post(route('hearings.store'), $hearingData)->assertRedirect(route('cases.open', $case));
        $this->assertDatabaseHas('mediation_sessions', ['case_id' => $case->id, 'created_by' => $secretary->id]);
    }

    public function test_captain_role_no_longer_has_case_access(): void
    {
        $formerCaptain = $this->official('Barangay Captain');

        $this->actingAs($formerCaptain)->get(route('cases.index'))->assertForbidden();
        $this->get(route('cases.create'))->assertForbidden();
        $this->assertDatabaseCount('cases', 0);
    }

    public function test_secretary_can_access_ltia_but_cannot_submit_hidden_initial_assessment_action(): void
    {
        $secretary = $this->official('Barangay Secretary');
        $case = $this->register($secretary);
        $this->actingAs($secretary)->get(route('annual-presentations.index'))->assertOk();
        $this->get(route('cases.show', $case))->assertOk()->assertDontSee('Initial assessment');
        $this->post(route('cases.assessment.store', $case), [
            'eligible_for_kp' => 1,
            'proper_venue' => 1,
            'assessment_result' => 'Accepted for KP Proceedings',
            'assessment_date' => '2026-12-04',
        ])->assertForbidden();
        $this->assertDatabaseMissing('case_assessments', ['case_id' => $case->id]);
        $this->assertSame('Received', $case->fresh()->status);
    }

    public function test_historical_rejection_can_be_viewed_and_referred_by_secretary(): void
    {
        $secretary = $this->official('Barangay Secretary');
        $case = $this->register($secretary);
        $case->forceFill([
            'approval_status' => CaseModel::REJECTED,
            'rejection_reason' => 'Venue is outside this barangay.',
            'recommended_action' => 'Refer to the appropriate office.',
        ])->save();
        $this->assertSame(CaseModel::REJECTED, $case->approval_status);
        $this->assertSame('Received', $case->status);
        $this->assertSame('Pending', $case->case_outcome);
        $this->assertDatabaseCount('case_outcomes', 0);
        $this->assertDatabaseCount('mediation_sessions', 0);

        $referralInput = ['receiving_office' => 'Appropriate local office', 'referral_date' => '2026-12-04'];
        $this->actingAs($secretary)->get(route('cases.open', $case))->assertRedirect(route('cases.show', $case));
        $this->get(route('cases.show', $case))->assertOk()
            ->assertSee('Historical rejection details')->assertSee('Venue is outside this barangay.')
            ->assertSee('Refer to the appropriate office.')->assertDontSee('tab-hearings', false);
        $this->post(route('cases.referrals.store', $case), $referralInput)->assertRedirect();
        $this->post(route('cases.certificates.review', $case))->assertForbidden();
        $referral = $case->referrals()->sole();
        $this->post(route('cases.referrals.complete', [$case, $referral]))->assertRedirect();
        $this->assertSame('Completed', $referral->fresh()->status);
        $this->assertSame('Received', $case->fresh()->status);
    }

    public function test_legacy_pending_approval_cases_are_not_blocked_from_secretary_processing(): void
    {
        $secretary = $this->official('Barangay Secretary');
        $case = $this->register($secretary);
        $case->forceFill(['approval_status' => 'Pending Approval'])->save();

        $this->actingAs($secretary)->get(route('cases.show', $case))->assertOk();
        $this->get(route('cases.edit', $case))->assertOk();
        $this->assertTrue($case->fresh()->permitsCaseProcessing());
    }

    public function test_case_registration_does_not_create_captain_notifications(): void
    {
        $secretary = $this->official('Barangay Secretary');
        $case = $this->register($secretary);

        $this->actingAs($secretary)->getJson(route('notifications.feed'))
            ->assertOk()->assertJsonPath('unread', 0);
        $this->assertDatabaseMissing('case_notifications', ['case_id' => $case->id]);
    }

    public function test_processing_follows_saved_hearing_documents_service_and_conciliation(): void
    {
        $this->travelTo(Carbon::parse('2026-12-08 10:00'));
        $secretary = $this->official('Barangay Secretary');
        $case = $this->register($secretary);
        $this->actingAs($secretary);
        foreach (['document_official_name' => 'Fictional Official', 'document_official_title' => 'Punong Barangay'] as $key => $value) {
            SystemSetting::updateOrCreate(['key' => $key], ['value' => $value, 'group' => 'system']);
        }
        $hearingData = [
            'case_id' => $case->id, 'scheduled_date' => '2026-12-08', 'scheduled_hour' => 8,
            'scheduled_minute' => 0, 'scheduled_period' => 'AM',
        ];
        $this->post(route('hearings.store'), [...$hearingData, 'hearing_type' => 'Mediation'])->assertRedirect(route('cases.open', $case));
        $hearing = $case->mediationSessions()->sole();
        $documents = fn (string $type): string => route('cases.show', [$case, 'document' => $type]).'#tab-documents';
        $partyId = $case->parties()->where('role', 'respondent')->sole()->id;
        $summonsPreparation = route('cases.show', [$case, 'document' => 'summons', 'hearing_id' => $hearing->id, 'party_id' => $partyId]).'#tab-documents';
        $this->get(route('cases.open', $case))->assertRedirect($summonsPreparation);
        $this->get($summonsPreparation)->assertOk()->assertSee('name="party_id" value="'.$partyId.'"', false);

        foreach (['notice', 'summons'] as $type) {
            $this->post(route('cases.documents.store', $case), [
                'type' => $type, 'prepared_date' => '2026-12-08', 'hearing_id' => $hearing->id, 'party_id' => $partyId,
                'document_language' => 'en', 'document_language_confirmed' => 1,
            ])->assertRedirect(route('cases.documents.show', [$case, $case->documents()->where('type', $type)->sole()]));
            $document = $case->documents()->where('type', $type)->sole();
            if ($type === 'summons') {
                self::assertSame('', $document->snapshot['hearing_location']);
                $this->get(route('cases.documents.show', [$case, $document]))->assertOk()
                    ->assertSee('Print summons')->assertSee('SUMMONS');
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
            'document_language' => 'en', 'document_language_confirmed' => 1,
        ])->assertRedirect(route('cases.documents.show', [$case, $case->documents()->where('type', 'return')->whereNotNull('snapshot->service->id')->sole()]));
        $this->get(route('cases.open', $case))->assertRedirect(route('hearings.show', $hearing).'#proceedings');
        $this->assertSame('Scheduled', $hearing->fresh()->status);
        $this->assertSame('Scheduled', $case->fresh()->status);

        foreach (['Under Mediation', 'For Pangkat Constitution'] as $status) {
            $statusData = ['status' => $status];
            if ($status === 'For Pangkat Constitution') {
            }
            $this->patch(route('hearings.status', $hearing), $statusData)->assertRedirect(route('cases.open', $case));
        }
        $this->get(route('cases.open', $case))->assertRedirect(route('hearings.show', [$hearing, 'step' => 'pangkat']).'#proceedings');
        $this->patch(route('hearings.status', $hearing), ['status' => 'Pending Conciliation'])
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
        $this->get(route('cases.certificates.show', [$case, $certificate]))->assertOk()->assertSee('Prepare selected CFA');
        $this->post(route('cases.certificates.store', $case))->assertRedirect(route('cases.certificates.show', [$case, $certificate]));
        $this->get(route('cases.certificates.show', [$case, $certificate]))->assertOk()->assertSee('Certificate to File Action print preview')
            ->assertSee('Pangkat Chairman')->assertSee('DRAFT');
    }

    public function test_settlement_opens_documentation_and_a_closed_case_opens_the_overview(): void
    {
        $secretary = $this->official('Barangay Secretary');
        $case = $this->register($secretary);
        $this->actingAs($secretary);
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

    private function register(User $registrar): CaseModel
    {
        $category = CaseCategory::firstOrCreate(['name' => 'Fictional neighborhood concerns'], ['is_active' => true]);
        $response = $this->actingAs($registrar)->post(route('cases.store'), [
            'category_id' => $category->id,
            'complainant_name' => 'Fictional first resident',
            'respondent_name' => 'Fictional second resident',
            'complaint_date' => '2026-12-04',
            'complaint_description' => 'Fictional narrative for the isolated test database.',
            'requested_relief' => 'A meeting regarding an agreed boundary.',
        ]);
        $generatedTitle = 'Fictional first resident vs. Fictional second resident';
        $case = CaseModel::where('title', $generatedTitle)->sole();
        $response->assertRedirect(route('cases.open', $case))->assertSessionHasNoErrors();

        return $case;
    }
}
