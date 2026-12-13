<?php

namespace Tests\Feature;

use App\Models\CaseCategory;
use App\Models\CaseModel;
use App\Models\CaseReferral;
use App\Models\MediationSession;
use App\Models\Resident;
use App\Models\SystemSetting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CaseLifecycleControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_unresolved_outcome_requires_reason_and_date(): void
    {
        $user = $this->administrator();
        $case = $this->createCase('Under Conciliation');
        $this->recordFinalConciliation($case);

        $response = $this->actingAs($user)
            ->from(route('cases.show', $case))
            ->post(route('cases.unresolved', $case), []);

        $response->assertRedirect(route('cases.show', $case))
            ->assertSessionHasErrors(['reason', 'outcome_date']);
        $this->assertDatabaseHas('cases', ['id' => $case->id, 'status' => 'Under Conciliation']);
        $this->assertDatabaseCount('case_outcomes', 0);
    }

    public function test_case_can_be_marked_unresolved_without_being_closed_or_referred(): void
    {
        $user = $this->administrator();
        $case = $this->createCase('Under Conciliation');
        $this->recordFinalConciliation($case);

        $response = $this->actingAs($user)->post(route('cases.unresolved', $case), [
            'reason' => 'The parties did not reach an agreement.',
            'outcome_date' => '2026-11-20',
        ]);

        $response->assertRedirect(route('cases.open', $case))
            ->assertSessionHas('success', 'Non-settlement outcome recorded. The case remains open.');
        $this->assertDatabaseHas('cases', [
            'id' => $case->id,
            'status' => 'Unresolved',
            'case_outcome' => 'Unresolved',
            'closed_at' => null,
        ]);
        $this->assertDatabaseHas('case_outcomes', [
            'case_id' => $case->id,
            'reason' => 'The parties did not reach an agreement.',
            'recorded_by' => $user->id,
        ]);
        $this->assertSame('2026-11-20', $case->outcomes()->sole()->outcome_date->toDateString());
        $this->assertDatabaseCount('case_referrals', 0);

        $this->actingAs($user)->get(route('cases.show', $case))
            ->assertOk()
            ->assertSee('Non-settlement outcome')
            ->assertSee('The parties did not reach an agreement.');
    }

    public function test_case_history_is_displayed_in_chronological_order_with_responsible_user(): void
    {
        $user = $this->administrator();
        $case = $this->createCase();
        $later = now()->subMinute();
        $earlier = now()->subMinutes(2);

        DB::table('case_updates')->insert([
            [
                'case_id' => $case->id,
                'user_id' => $user->id,
                'type' => 'status',
                'message' => 'Later history action',
                'created_at' => $later,
                'updated_at' => $later,
            ],
            [
                'case_id' => $case->id,
                'user_id' => $user->id,
                'type' => 'status',
                'message' => 'Earlier history action',
                'created_at' => $earlier,
                'updated_at' => $earlier,
            ],
        ]);

        $response = $this->actingAs($user)->get(route('cases.show', $case));

        $response->assertOk()
            ->assertSee('Earlier history action')
            ->assertSee('Later history action')
            ->assertSee($user->name);
        $this->assertLessThan(
            strpos($response->getContent(), 'Later history action'),
            strpos($response->getContent(), 'Earlier history action'),
        );
    }

    public function test_unprivileged_user_cannot_mark_case_unresolved(): void
    {
        $user = User::factory()->create(['role' => 'Lupon Member', 'status' => 'Active']);
        $case = $this->createCase();

        $response = $this->actingAs($user)->post(route('cases.unresolved', $case), [
            'reason' => 'No agreement.',
            'outcome_date' => '2026-11-20',
        ]);

        $response->assertStatus(403);
        $this->assertDatabaseHas('cases', ['id' => $case->id, 'status' => 'Under Mediation']);
        $this->assertDatabaseCount('case_outcomes', 0);
    }

    public function test_legacy_status_endpoint_is_removed(): void
    {
        $user = $this->administrator();
        $case = $this->createCase();

        $response = $this->actingAs($user)->post('/cases/'.$case->id.'/status', ['status' => 'Unresolved']);

        $response->assertNotFound();
        $this->assertDatabaseHas('cases', ['id' => $case->id, 'status' => 'Under Mediation']);
        $this->assertDatabaseCount('case_outcomes', 0);
    }

    public function test_legacy_status_endpoint_cannot_change_a_case_directly(): void
    {
        $user = $this->administrator();
        $case = $this->createCase('Scheduled');

        $response = $this->actingAs($user)->post('/cases/'.$case->id.'/status', ['status' => 'Under Mediation']);

        $response->assertNotFound();
        $this->assertDatabaseHas('cases', ['id' => $case->id, 'status' => 'Scheduled']);
        $this->assertDatabaseCount('case_updates', 0);
    }

    public function test_referrals_are_optional_and_can_be_completed_explicitly(): void
    {
        $user = $this->administrator();
        $case = $this->createCaseWithOutcome();

        $response = $this->actingAs($user)->post(route('cases.referrals.store', $case), [
            'receiving_office' => 'Receiving Office',
            'referral_date' => '2026-11-21',
            'reference_number' => 'REF-100',
        ]);

        $referral = CaseReferral::query()->sole();
        $response->assertRedirect(route('cases.open', $case))
            ->assertSessionHas('success', 'Referral recorded as pending.');
        $this->assertDatabaseHas('case_referrals', [
            'id' => $referral->id,
            'case_id' => $case->id,
            'status' => 'Pending',
            'recorded_by' => $user->id,
        ]);
        $this->assertDatabaseHas('cases', ['id' => $case->id, 'status' => 'Unresolved', 'closed_at' => null]);

        $this->actingAs($user)->post(route('cases.referrals.store', $case), [
            'receiving_office' => 'Receiving Office',
            'referral_date' => '2026-11-21',
            'reference_number' => 'REF-100',
        ])->assertSessionHas('info', 'This referral is already recorded; no duplicate was created.');
        $this->assertDatabaseCount('case_referrals', 1);
        $this->assertDatabaseCount('case_updates', 1);

        $response = $this->actingAs($user)
            ->from(route('cases.show', $case))
            ->post(route('cases.referrals.complete', [$case, $referral]));

        $response->assertRedirect(route('cases.open', $case))
            ->assertSessionHas('success', 'Referral marked completed.');
        $this->assertDatabaseHas('case_referrals', [
            'id' => $referral->id,
            'status' => 'Completed',
            'completed_by' => $user->id,
        ]);
        $this->assertDatabaseHas('cases', [
            'id' => $case->id,
            'status' => 'Referred',
            'case_outcome' => 'Unresolved',
        ]);

        $this->actingAs($user)
            ->from(route('cases.show', $case))
            ->post(route('cases.referrals.complete', [$case, $referral]))
            ->assertSessionHasErrors('referral');
        $this->assertDatabaseCount('case_updates', 3);

        $this->actingAs($user)->get(route('cases.show', $case))
            ->assertOk()
            ->assertViewHas('nextAction', ['label' => 'Review case closure', 'url' => '#tab-closure']);
    }

    public function test_referrals_cannot_be_recorded_for_settled_cases(): void
    {
        $user = $this->administrator();
        $case = $this->createCase('Settled');

        $response = $this->actingAs($user)->post(route('cases.referrals.store', $case), [
            'receiving_office' => 'Receiving Office',
            'referral_date' => '2026-11-21',
        ]);

        $response->assertRedirect(route('cases.show', $case))
            ->assertSessionHas('error', 'Referrals can only be recorded for unresolved cases.');
        $this->assertDatabaseCount('case_referrals', 0);
    }

    public function test_cfa_review_requires_final_conciliation_and_authorized_verification(): void
    {
        $user = $this->authorizedCertificateUser();
        $case = $this->createCaseWithOutcome();
        $case->mediationSessions()->delete();

        $response = $this->actingAs($user)->post(route('cases.certificates.review', $case), [
            'eligibility_verified' => '1',
        ]);

        $response->assertSessionHasErrors([
            'eligibility_verified' => 'The case record does not show final conciliation proceedings for this CFA form.',
        ]);
        $this->assertDatabaseCount('case_certificates', 0);

        $case->mediationSessions()->create([
            'title' => 'Final conciliation',
            'scheduled_at' => '2026-11-20 10:00:00',
            'status' => 'Under Conciliation',
        ]);
        $response = $this->actingAs($user)->from(route('cases.show', $case))
            ->post(route('cases.certificates.review', $case), []);

        $response->assertRedirect(route('cases.show', $case))
            ->assertSessionHasErrors('eligibility_verified');
        $this->assertDatabaseCount('case_certificates', 0);

        $this->actingAs($user)->post(route('cases.certificates.review', $case), [
            'eligibility_verified' => '1',
        ])->assertRedirect(route('cases.certificates.show', [$case, $case->certificates()->sole()]));

        $this->actingAs($user)->get(route('cases.show', $case))
            ->assertOk()
            ->assertViewHas('nextAction', ['label' => 'Prepare CFA for printing', 'url' => route('cases.certificates.show', [$case, $case->certificates()->sole()])]);
    }

    public function test_cfa_review_and_draft_preparation_are_separate_and_use_the_kp_form_twenty_a_template(): void
    {
        $user = $this->authorizedCertificateUser();
        $case = $this->createCaseWithOutcome();

        $response = $this->actingAs($user)->post(route('cases.certificates.review', $case), [
            'eligibility_verified' => '1',
        ]);

        $certificate = $case->certificates()->sole();
        $response->assertRedirect(route('cases.certificates.show', [$case, $certificate]))
            ->assertSessionHas('success', 'CFA eligibility review recorded. This does not itself establish legal eligibility.');
        $this->assertDatabaseHas('case_certificates', [
            'id' => $certificate->id,
            'status' => 'Eligibility Reviewed',
            'eligibility_verified' => 1,
            'eligibility_verified_by' => $user->id,
            'approved_at' => null,
            'issued_at' => null,
        ]);

        $this->actingAs($user)->post(route('cases.certificates.review', $case), [
            'eligibility_verified' => '1',
        ])->assertRedirect(route('cases.certificates.show', [$case, $certificate]));
        $this->assertDatabaseCount('case_certificates', 1);
        $this->assertDatabaseCount('case_updates', 1);

        $response = $this->actingAs($user)->post(route('cases.certificates.store', $case));
        $response->assertRedirect(route('cases.certificates.show', [$case, $certificate]))
            ->assertSessionHas('success', 'CFA draft prepared for review. It has not been approved or issued.');
        $certificate->refresh();
        $this->assertSame('Draft', $certificate->status);
        $this->assertStringContainsString('KP Form No. 20-A', $certificate->rendered_text);
        $this->assertStringContainsString($case->case_number, $certificate->rendered_text);
        $this->assertStringContainsString('The Pangkat ng Tagapagkasundo was constituted but the personal confrontation before the Pangkat likewise did not result into a settlement;', $certificate->rendered_text);

        $this->actingAs($user)->get(route('cases.certificates.show', [$case, $certificate]))
            ->assertOk()
            ->assertSee('Save CFA as PDF')
            ->assertSee('DRAFT')
            ->assertSee('not been confirmed by an authorized certificate manager')
            ->assertSee($case->case_number)
            ->assertSee('the personal confrontation before the Pangkat likewise did not result into a settlement');

        $this->actingAs($user)->from(route('cases.certificates.show', [$case, $certificate]))
            ->post(route('cases.certificates.approve', [$case, $certificate]))
            ->assertRedirect(route('cases.certificates.show', [$case, $certificate]))
            ->assertSessionHasErrors('certificate');
        $this->assertDatabaseHas('case_certificates', [
            'id' => $certificate->id,
            'status' => 'Draft',
            'approved_by' => null,
            'issued_at' => null,
        ]);
    }

    public function test_existing_cfa_draft_can_be_refreshed_from_the_current_form_template(): void
    {
        $user = $this->authorizedCertificateUser();
        $case = $this->createCaseWithOutcome();

        $this->actingAs($user)->post(route('cases.certificates.review', $case), [
            'eligibility_verified' => '1',
        ])->assertRedirect();
        $certificate = $case->certificates()->sole();
        $this->actingAs($user)->post(route('cases.certificates.store', $case))->assertRedirect();
        $certificate->update(['rendered_text' => 'Manual draft edit that should be replaced.']);

        SystemSetting::query()->updateOrCreate(
            ['key' => 'cfa_template_unsuccessful_conciliation'],
            ['group' => 'system', 'value' => 'Updated official wording for {{case_number}}.'],
        );

        $this->actingAs($user)->post(route('cases.certificates.store', $case), [
            'refresh_draft' => '1',
        ])->assertRedirect(route('cases.certificates.show', [$case, $certificate]))
            ->assertSessionHas('success', 'CFA draft refreshed from the current form template. Review it before approval or printing.');

        $this->assertSame('Updated official wording for '.$case->case_number.'.', $certificate->fresh()->rendered_text);
        $this->assertDatabaseHas('case_updates', [
            'case_id' => $case->id,
            'type' => 'certificate',
            'message' => 'CFA draft refreshed from the current form template and case information. The draft is not approved or issued.',
        ]);
    }

    public function test_cfa_repudiation_form_requires_a_recorded_settlement_and_saves_the_supporting_facts(): void
    {
        $user = $this->authorizedCertificateUser();
        $case = $this->createCase();
        $facts = 'Settlement dated December 1, 2026 was repudiated by the respondent on December 4, 2026.';

        $this->actingAs($user)->from(route('cases.show', $case))
            ->post(route('cases.certificates.review', $case), [
                'eligibility_verified' => '1',
                'certificate_type' => 'repudiated_settlement',
                'basis_details' => $facts,
            ])
            ->assertRedirect(route('cases.show', $case))
            ->assertSessionHasErrors('eligibility_verified');
        $this->assertDatabaseCount('case_certificates', 0);

        $case->resolution()->create([
            'settlement_agreement' => 'The parties agreed to resolve the dispute.',
            'final_resolution' => 'The parties reached an amicable settlement.',
            'successful_settlement' => true,
            'settlement_date' => '2026-12-01',
            'recorded_by' => $user->id,
        ]);

        $this->actingAs($user)->post(route('cases.certificates.review', $case), [
            'eligibility_verified' => '1',
            'certificate_type' => 'repudiated_settlement',
            'basis_details' => $facts,
        ])->assertRedirect();

        $certificate = $case->certificates()->sole();
        $this->assertSame('repudiated_settlement', json_decode($certificate->template_snapshot, true)['certificate_type']);
        $this->actingAs($user)->post(route('cases.certificates.store', $case))
            ->assertRedirect(route('cases.certificates.show', [$case, $certificate]));

        $certificate->refresh();
        $this->assertSame('KP Form 20', json_decode($certificate->template_snapshot, true)['form_number']);
        $this->assertSame($facts, json_decode($certificate->template_snapshot, true)['basis_details']);
        $this->assertStringContainsString('A settlement was reached.', $certificate->rendered_text);
        $this->assertStringContainsString('The settlement has been repudiated in a statement sworn to before the Punong Barangay', $certificate->rendered_text);
    }

    public function test_cfa_nonappearance_form_requires_recorded_conciliation_no_show_and_supporting_facts(): void
    {
        $user = $this->authorizedCertificateUser();
        $case = $this->createCase();
        $facts = 'Respondent was served notice for the December 7 hearing and did not appear.';

        $this->actingAs($user)->from(route('cases.show', $case))
            ->post(route('cases.certificates.review', $case), [
                'eligibility_verified' => '1',
                'certificate_type' => 'respondent_nonappearance',
                'basis_details' => $facts,
            ])
            ->assertRedirect(route('cases.show', $case))
            ->assertSessionHasErrors('eligibility_verified');

        $case->mediationSessions()->create([
            'hearing_type' => 'Conciliation',
            'title' => 'Conciliation hearing',
            'scheduled_at' => '2026-12-07 10:00:00',
            'status' => 'No-show',
        ]);

        $this->actingAs($user)->post(route('cases.certificates.review', $case), [
            'eligibility_verified' => '1',
            'certificate_type' => 'respondent_nonappearance',
        ])->assertSessionHasErrors('basis_details');
        $this->assertDatabaseCount('case_certificates', 0);

        $this->actingAs($user)->post(route('cases.certificates.review', $case), [
            'eligibility_verified' => '1',
            'certificate_type' => 'respondent_nonappearance',
            'basis_details' => $facts,
        ])->assertRedirect();

        $certificate = $case->certificates()->sole();
        $this->actingAs($user)->post(route('cases.certificates.store', $case))
            ->assertRedirect(route('cases.certificates.show', [$case, $certificate]));
        $certificate->refresh();
        $this->assertSame('KP Form 20-B', json_decode($certificate->template_snapshot, true)['form_number']);
        $snapshot = json_decode($certificate->template_snapshot, true);
        $this->assertSame($facts, $snapshot['basis_details']);
        $this->assertStringContainsString('willfully failed or refused to appear without justifiable reason', $certificate->rendered_text);
    }

    public function test_approved_template_allows_authorized_approval_and_issuance_without_duplicate_history(): void
    {
        $user = $this->authorizedCertificateUser();
        $case = $this->createCaseWithOutcome();
        SystemSetting::create([
            'group' => 'system',
            'key' => 'cfa_template_unsuccessful_conciliation',
            'value' => 'Approved wording {{case_number}} {{authorized_signatories}}',
        ]);
        SystemSetting::create(['group' => 'system', 'key' => 'cfa_forms_approved', 'value' => '1']);
        SystemSetting::create(['group' => 'system', 'key' => 'cfa_paper_size', 'value' => 'Legal']);
        SystemSetting::create(['group' => 'system', 'key' => 'cfa_authorized_signatories', 'value' => 'Configured signatory details']);

        $this->actingAs($user)->post(route('cases.certificates.review', $case), [
            'eligibility_verified' => '1',
        ])->assertRedirect();
        $certificate = $case->certificates()->sole();

        $this->actingAs($user)->post(route('cases.certificates.store', $case))
            ->assertRedirect(route('cases.certificates.show', [$case, $certificate]));
        $certificate->refresh();
        $this->assertStringContainsString('Approved wording '.$case->case_number, $certificate->rendered_text);
        $this->assertStringContainsString('Configured signatory details', $certificate->rendered_text);
        $this->assertStringContainsString('"paper_size":"Legal"', $certificate->template_snapshot);

        $this->actingAs($user)->from(route('cases.certificates.show', [$case, $certificate]))
            ->post(route('cases.certificates.issue', [$case, $certificate]))
            ->assertRedirect(route('cases.certificates.show', [$case, $certificate]))
            ->assertSessionHasErrors('certificate');

        $this->actingAs($user)->from(route('cases.certificates.show', [$case, $certificate]))
            ->post(route('cases.certificates.approve', [$case, $certificate]))
            ->assertRedirect()
            ->assertSessionHas('success', 'CFA draft approved. It has not been issued.');

        $certificate->refresh();
        $this->actingAs($user)->from(route('cases.certificates.show', [$case, $certificate]))
            ->post(route('cases.certificates.approve', [$case, $certificate]))
            ->assertRedirect()
            ->assertSessionHasErrors('certificate');

        $this->actingAs($user)->from(route('cases.certificates.show', [$case, $certificate]))
            ->post(route('cases.certificates.issue', [$case, $certificate]))
            ->assertRedirect()
            ->assertSessionHas('success', 'CFA issued and recorded.');

        $certificate->refresh();
        $this->actingAs($user)->from(route('cases.certificates.show', [$case, $certificate]))
            ->post(route('cases.certificates.issue', [$case, $certificate]))
            ->assertRedirect()
            ->assertSessionHasErrors('certificate');

        $this->assertDatabaseCount('case_updates', 4);
        $this->assertDatabaseHas('case_certificates', [
            'id' => $certificate->id,
            'status' => 'Issued',
            'issued_by' => $user->id,
        ]);
    }

    public function test_cfa_draft_edits_are_persisted_without_duplicate_history_and_escaped_in_preview(): void
    {
        $user = $this->authorizedCertificateUser();
        $case = $this->createCaseWithOutcome();
        $this->actingAs($user)->post(route('cases.certificates.review', $case), [
            'eligibility_verified' => '1',
        ])->assertRedirect();
        $certificate = $case->certificates()->sole();
        $this->actingAs($user)->post(route('cases.certificates.store', $case))->assertRedirect();

        $editedText = 'Reviewed certificate for '.$case->case_number."\n<script>alert('draft')</script>";
        $response = $this->actingAs($user)
            ->from(route('cases.certificates.show', [$case, $certificate]))
            ->put(route('cases.certificates.update', [$case, $certificate]), [
                'rendered_text' => $editedText,
            ]);

        $response->assertRedirect(route('cases.certificates.show', [$case, $certificate]))
            ->assertSessionHas('success', 'CFA draft updated.');
        $this->assertDatabaseHas('case_certificates', [
            'id' => $certificate->id,
            'rendered_text' => $editedText,
            'status' => 'Draft',
        ]);
        $this->assertDatabaseCount('case_updates', 3);

        $this->actingAs($user)->put(route('cases.certificates.update', [$case, $certificate]), [
            'rendered_text' => $editedText,
        ])->assertSessionHas('success', 'CFA draft updated.');
        $this->assertDatabaseCount('case_updates', 3);

        $this->actingAs($user)->get(route('cases.certificates.show', [$case, $certificate]))
            ->assertOk()
            ->assertSee('&lt;script&gt;alert(&#039;draft&#039;)&lt;/script&gt;', false)
            ->assertDontSee("<script>alert('draft')</script>", false);
    }

    public function test_user_without_cfa_authorization_cannot_review_certificate_eligibility(): void
    {
        $user = User::factory()->create(['role' => 'Barangay Secretary', 'status' => 'Active']);
        $case = $this->createCaseWithOutcome();
        $response = $this->actingAs($user)->post(route('cases.certificates.review', $case), [
            'eligibility_verified' => '1',
        ]);

        $response->assertStatus(403);
        $this->assertDatabaseCount('case_certificates', 0);
    }

    public function test_case_closure_requires_a_reason_and_preserves_a_searchable_viewable_case(): void
    {
        $user = $this->administrator();
        $case = $this->createCaseWithOutcome();

        $response = $this->actingAs($user)
            ->from(route('cases.show', $case))
            ->post(route('cases.close', $case), []);

        $response->assertRedirect(route('cases.show', $case))
            ->assertSessionHasErrors(['closure_reason', 'closure_date']);
        $this->assertDatabaseHas('cases', ['id' => $case->id, 'status' => 'Unresolved', 'closed_at' => null]);

        $this->actingAs($user)->post(route('cases.close', $case), [
            'closure_reason' => 'The case is complete.',
            'closure_date' => now()->format('Y-m-d'),
        ])->assertRedirect(route('cases.show', $case));

        $this->assertDatabaseHas('cases', [
            'id' => $case->id,
            'status' => 'Closed',
            'closure_reason' => 'The case is complete.',
            'closed_by' => $user->id,
        ]);
        $this->assertDatabaseHas('cases', ['id' => $case->id, 'case_outcome' => 'Unresolved']);
        $this->assertDatabaseHas('case_updates', [
            'case_id' => $case->id,
            'type' => 'closure',
            'user_id' => $user->id,
        ]);
        $this->actingAs($user)
            ->from(route('cases.show', $case))
            ->post(route('cases.close', $case), [
                'closure_reason' => 'Duplicate close attempt.',
                'closure_date' => now()->format('Y-m-d'),
            ])
            ->assertSessionHasErrors('closure_reason');
        $this->assertDatabaseCount('case_updates', 1);

        $this->actingAs($user)->get(route('cases.index', ['search' => $case->case_number]))
            ->assertOk()
            ->assertSee($case->case_number);
        $this->actingAs($user)->get(route('cases.show', $case))
            ->assertOk()
            ->assertSee('The case is complete.')
            ->assertDontSee(route('cases.edit', $case));
        $this->assertModelExists($case);
    }

    public function test_case_closure_is_blocked_while_a_referral_is_pending(): void
    {
        $user = $this->administrator();
        $case = $this->createCaseWithOutcome();
        $referral = $case->referrals()->create([
            'receiving_office' => 'Receiving Office',
            'referral_date' => '2026-11-21',
            'status' => 'Pending',
            'recorded_by' => $user->id,
        ]);

        $response = $this->actingAs($user)
            ->from(route('cases.show', $case))
            ->post(route('cases.close', $case), [
                'closure_reason' => 'The case is complete.',
                'closure_date' => now()->format('Y-m-d'),
            ]);

        $response->assertRedirect(route('cases.show', $case))
            ->assertSessionHasErrors([
                'closure_reason' => 'Complete or otherwise resolve each pending referral before closing this case.',
            ]);
        $this->assertDatabaseHas('cases', ['id' => $case->id, 'status' => 'Unresolved', 'closed_at' => null]);
        $this->assertDatabaseHas('case_referrals', ['id' => $referral->id, 'status' => 'Pending']);
        $this->assertDatabaseMissing('case_updates', ['case_id' => $case->id, 'type' => 'closure']);
    }

    public function test_dashboard_counts_each_case_once_in_the_current_workflow_or_final_outcome(): void
    {
        $user = $this->administrator();
        $settledCase = $this->createCase('Closed');
        $settledCase->update(['case_outcome' => 'Settled', 'closed_at' => now()]);
        $unresolvedCase = $this->createCase('Closed');
        $unresolvedCase->update(['case_outcome' => 'Unresolved', 'closed_at' => now()]);
        $referredCase = $this->createCase('Closed');
        $referredCase->update(['case_outcome' => 'Unresolved', 'closed_at' => now()]);
        $referredCase->updates()->create(['type' => 'closure', 'message' => 'Case closed from Referred on 2026-11-24.']);
        $this->createCase('Pending Conciliation')->update(['case_outcome' => 'Unresolved']);
        $this->createCase('For Pangkat Constitution');
        $this->createCase('For Documentation');
        $this->createCase('Under Conciliation')->update(['case_outcome' => 'Unresolved']);
        $this->createCase('Arbitration');
        $this->createCase('Referred')->update(['case_outcome' => 'Unresolved']);

        $response = $this->actingAs($user)->get(route('dashboard'));

        $response->assertOk()
            ->assertViewHas('totalCaseCount', 9)
            ->assertViewHas('caseCounts', fn ($caseCounts): bool => $caseCounts->get('Resolved') === 1
                && $caseCounts->get('Unresolved') === 1
                && $caseCounts->get('Pending') === 3
                && $caseCounts->get('Under Mediation') === 2
                && $caseCounts->get('Referred') === 2);
    }

    private function administrator(): User
    {
        return User::factory()->create(['role' => 'Administrator', 'status' => 'Active']);
    }

    private function authorizedCertificateUser(): User
    {
        return User::factory()->create([
            'role' => 'Barangay Secretary',
            'status' => 'Active',
            'can_manage_certificates' => true,
        ]);
    }

    private function createCaseWithOutcome(): CaseModel
    {
        $case = $this->createCase('Unresolved');
        $case->update(['case_outcome' => 'Unresolved']);
        $case->outcomes()->create([
            'reason' => 'The parties did not reach an agreement.',
            'outcome_date' => '2026-11-20',
            'recorded_by' => $this->administrator()->id,
        ]);
        $this->recordFinalConciliation($case);

        return $case;
    }

    private function recordFinalConciliation(CaseModel $case): MediationSession
    {
        return $case->mediationSessions()->create([
            'title' => 'Final conciliation hearing',
            'scheduled_at' => '2026-11-20 10:00:00',
            'status' => 'Under Conciliation',
        ]);
    }

    private function createCase(string $status = 'Under Mediation'): CaseModel
    {
        $complainant = Resident::create([
            'full_name' => 'Lifecycle Complainant',
            'address' => 'Test address',
        ]);
        $category = CaseCategory::firstOrCreate(['name' => 'Lifecycle category']);

        return CaseModel::create([
            'case_number' => 'BRJ-2026-'.str_pad((string) (CaseModel::count() + 1), 4, '0', STR_PAD_LEFT),
            'title' => 'Lifecycle test complaint',
            'complainant_id' => $complainant->id,
            'category_id' => $category->id,
            'status' => $status,
            'incident_date' => '2026-11-19',
            'complaint_date' => '2026-11-20',
            'incident_location' => 'Test location',
            'complaint_description' => 'Complaint description.',
        ]);
    }
}
