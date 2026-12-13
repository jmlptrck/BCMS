<?php

namespace Tests\Feature;

use App\Models\CaseCategory;
use App\Models\CaseModel;
use App\Models\Resident;
use App\Models\Resolution;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ResolutionControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_successful_resolution_is_recorded_and_updates_case_status(): void
    {
        $user = $this->administrator();
        $case = $this->createCase('Under Mediation');

        $response = $this->actingAs($user)->post(route('resolutions.store'), [
            'case_id' => $case->id,
            'final_resolution' => 'The parties agreed to settle.',
            'settlement_date' => '2026-12-10',
            'successful_settlement' => '1',
            'remarks' => 'This legacy field is ignored.',
        ]);

        $response->assertRedirect(route('cases.open', $case))
            ->assertSessionHas('success', 'Resolution recorded successfully.');
        $this->assertDatabaseHas('resolutions', [
            'case_id' => $case->id,
            'final_resolution' => 'The parties agreed to settle.',
            'successful_settlement' => 1,
            'remarks' => null,
        ]);
        $this->assertDatabaseHas('cases', [
            'id' => $case->id,
            'status' => 'Settled',
            'case_outcome' => 'Settled',
        ]);
        $this->assertDatabaseHas('case_updates', [
            'case_id' => $case->id,
            'type' => 'resolution',
        ]);
    }

    public function test_unsettled_resolution_requires_a_reason_and_outcome_date(): void
    {
        $user = $this->administrator();
        $case = $this->createCase();

        $response = $this->actingAs($user)->from(route('resolutions.create'))->post(route('resolutions.store'), [
            'case_id' => $case->id,
            'final_resolution' => 'No agreement was reached.',
            'successful_settlement' => '0',
        ]);

        $response->assertRedirect(route('resolutions.create'))
            ->assertSessionHasErrors(['unresolved_reason', 'settlement_date']);
        $this->assertDatabaseCount('resolutions', 0);
    }

    public function test_unsettled_resolution_records_an_outcome_without_creating_a_referral(): void
    {
        $user = $this->administrator();
        $case = $this->createCase('Under Conciliation');
        $this->recordFinalConciliation($case);

        $response = $this->actingAs($user)->post(route('resolutions.store'), [
            'case_id' => $case->id,
            'final_resolution' => 'No agreement was reached.',
            'settlement_date' => '2026-11-20',
            'successful_settlement' => '0',
            'unresolved_reason' => 'The parties did not reach an agreement.',
            'referral_details' => '',
        ]);

        $response->assertRedirect(route('cases.open', $case))
            ->assertSessionHas('success', 'Resolution recorded successfully.');
        $this->assertDatabaseHas('cases', [
            'id' => $case->id,
            'status' => 'Unresolved',
            'case_outcome' => 'Unresolved',
        ]);
        $this->assertDatabaseHas('case_outcomes', [
            'case_id' => $case->id,
            'reason' => 'The parties did not reach an agreement.',
        ]);
        $this->assertSame('2026-11-20', $case->outcomes()->sole()->outcome_date->toDateString());
        $this->assertDatabaseCount('case_referrals', 0);
    }

    public function test_unsettled_resolution_updates_an_existing_outcome_without_duplicating_it(): void
    {
        $user = $this->administrator();
        $case = $this->createCase();
        $case->update(['status' => 'Referred', 'case_outcome' => 'Unresolved']);
        $this->recordFinalConciliation($case);
        $case->outcomes()->create([
            'reason' => 'Initial non-settlement reason.',
            'outcome_date' => '2026-11-19',
            'recorded_by' => $user->id,
        ]);

        $response = $this->actingAs($user)->post(route('resolutions.store'), [
            'case_id' => $case->id,
            'final_resolution' => 'The parties did not reach an agreement.',
            'settlement_date' => '2026-11-20',
            'successful_settlement' => '0',
            'unresolved_reason' => 'Updated non-settlement reason.',
        ]);

        $response->assertRedirect(route('cases.open', $case))
            ->assertSessionHas('success', 'Resolution recorded successfully.');
        $this->assertDatabaseCount('case_outcomes', 1);
        $this->assertDatabaseHas('case_outcomes', [
            'case_id' => $case->id,
            'reason' => 'Updated non-settlement reason.',
        ]);
        $this->assertSame('2026-11-20', $case->outcomes()->sole()->outcome_date->toDateString());
        $this->assertDatabaseHas('resolutions', [
            'case_id' => $case->id,
            'successful_settlement' => 0,
        ]);
        $this->assertDatabaseHas('cases', [
            'id' => $case->id,
            'status' => 'Referred',
            'case_outcome' => 'Unresolved',
        ]);
    }

    public function test_unsettled_resolution_rejects_cases_that_have_not_reached_mediation(): void
    {
        $user = $this->administrator();
        $case = $this->createCase();

        $response = $this->actingAs($user)
            ->from(route('resolutions.create'))
            ->followingRedirects()
            ->post(route('resolutions.store'), [
                'case_id' => $case->id,
                'final_resolution' => 'No agreement was reached.',
                'settlement_date' => '2026-11-20',
                'successful_settlement' => '0',
                'unresolved_reason' => 'The parties did not reach an agreement.',
            ]);

        $response->assertOk()
            ->assertSee('A non-settlement outcome cannot be recorded while this case is Received.');
        $this->assertDatabaseCount('resolutions', 0);
        $this->assertDatabaseCount('case_outcomes', 0);
    }

    public function test_resolution_updates_ignore_remarks_and_add_history_only_when_values_change(): void
    {
        $user = $this->administrator();
        $case = $this->createCase('Under Mediation');
        $resolution = Resolution::create([
            'case_id' => $case->id,
            'final_resolution' => 'Original resolution.',
            'settlement_date' => '2026-12-10',
            'successful_settlement' => true,
            'recorded_by' => $user->id,
            'remarks' => 'Historical remarks.',
            'remarks' => 'Historical resolution remarks.',
        ]);
        $attributes = [
            'settlement_agreement' => 'Updated settlement agreement.',
            'final_resolution' => 'Updated final resolution.',
            'settlement_date' => '2026-12-12',
            'successful_settlement' => '1',
            'referral_details' => '',
            'unresolved_reason' => '',
            'remarks' => 'Updated remarks.',
        ];

        $response = $this->actingAs($user)->put(route('resolutions.update', $resolution), $attributes);

        $response->assertRedirect(route('cases.open', $case))
            ->assertSessionHas('success', 'Resolution updated successfully.');
        $this->assertDatabaseHas('resolutions', [
            'id' => $resolution->id,
            'settlement_agreement' => 'Updated settlement agreement.',
            'final_resolution' => 'Updated final resolution.',
            'remarks' => 'Historical resolution remarks.',
        ]);
        $this->assertSame('2026-12-12', $resolution->fresh()->settlement_date->toDateString());
        $this->assertDatabaseHas('cases', ['id' => $case->id, 'status' => 'Settled']);
        $this->assertDatabaseCount('case_updates', 2);
        $this->assertDatabaseHas('case_updates', [
            'case_id' => $case->id,
            'type' => 'status',
            'message' => 'Case status changed from Under Mediation to Settled. Resolution updated.',
        ]);

        $this->put(route('resolutions.update', $resolution), $attributes)
            ->assertRedirect(route('cases.open', $case))
            ->assertSessionHas('success', 'No resolution changes were needed.');
        $this->assertDatabaseCount('case_updates', 2);
    }

    public function test_unresolved_resolution_update_is_not_blocked_by_optional_referral_or_certificate_records(): void
    {
        $user = $this->administrator();
        $case = $this->createCase();
        $case->update(['status' => 'Referred', 'case_outcome' => 'Unresolved']);
        $this->recordFinalConciliation($case);
        $case->outcomes()->create([
            'reason' => 'The parties did not reach an agreement.',
            'outcome_date' => '2026-11-20',
            'recorded_by' => $user->id,
        ]);
        $case->referrals()->create([
            'receiving_office' => 'Receiving Office',
            'referral_date' => '2026-11-21',
            'status' => 'Completed',
            'recorded_by' => $user->id,
        ]);
        $case->certificates()->create([
            'template_snapshot' => 'Approved template.',
            'rendered_text' => 'Draft certificate.',
            'status' => 'Draft',
            'prepared_by' => $user->id,
            'prepared_at' => now(),
        ]);
        $resolution = Resolution::create([
            'case_id' => $case->id,
            'final_resolution' => 'No agreement was reached.',
            'settlement_date' => '2026-11-20',
            'successful_settlement' => false,
            'unresolved_reason' => 'The parties did not reach an agreement.',
            'recorded_by' => $user->id,
        ]);

        $response = $this->actingAs($user)->put(route('resolutions.update', $resolution), [
            'final_resolution' => 'The matter remains unresolved.',
            'settlement_date' => '2026-11-22',
            'successful_settlement' => '0',
            'unresolved_reason' => 'The parties still have not reached an agreement.',
            'referral_details' => '',
            'remarks' => null,
        ]);

        $response->assertRedirect(route('cases.open', $case))
            ->assertSessionHas('success', 'Resolution updated successfully.');
        $this->assertDatabaseHas('resolutions', [
            'id' => $resolution->id,
            'final_resolution' => 'The matter remains unresolved.',
            'unresolved_reason' => 'The parties still have not reached an agreement.',
            'remarks' => null,
        ]);
        $this->assertDatabaseCount('case_referrals', 1);
        $this->assertDatabaseCount('case_certificates', 1);
        $this->assertDatabaseCount('case_outcomes', 1);
        $this->assertDatabaseCount('case_updates', 1);
        $this->assertDatabaseHas('cases', [
            'id' => $case->id,
            'status' => 'Referred',
            'case_outcome' => 'Unresolved',
        ]);
    }

    public function test_nonsettlement_resolution_is_rejected_before_final_conciliation(): void
    {
        $user = $this->administrator();
        $case = $this->createCase('Under Mediation');

        $response = $this->actingAs($user)
            ->from(route('resolutions.create'))
            ->post(route('resolutions.store'), [
                'case_id' => $case->id,
                'final_resolution' => 'No agreement was reached.',
                'settlement_date' => '2026-11-20',
                'successful_settlement' => '0',
                'unresolved_reason' => 'The parties did not reach an agreement.',
            ]);

        $response->assertRedirect(route('resolutions.create'))
            ->assertSessionHasErrors([
                'case_id' => 'A non-settlement outcome cannot be recorded while this case is Under Mediation.',
            ]);
        $this->assertDatabaseCount('resolutions', 0);
        $this->assertDatabaseCount('case_outcomes', 0);
    }

    public function test_resolution_update_shows_validation_messages_and_preserves_input(): void
    {
        $user = $this->administrator();
        $case = $this->createCase();
        $resolution = Resolution::create([
            'case_id' => $case->id,
            'final_resolution' => 'Original resolution.',
            'settlement_date' => '2026-12-10',
            'successful_settlement' => true,
            'recorded_by' => $user->id,
            'remarks' => 'Historical remarks.',
        ]);

        $response = $this->actingAs($user)
            ->from(route('resolutions.edit', $resolution))
            ->followingRedirects()
            ->put(route('resolutions.update', $resolution), [
                'settlement_agreement' => 'Preserved settlement agreement.',
                'final_resolution' => 'Preserved final resolution.',
                'settlement_date' => 'not-a-date',
                'successful_settlement' => '1',
                'referral_details' => '',
                'unresolved_reason' => '',
                'remarks' => 'Attempted new remarks.',
            ]);

        $response->assertOk()
            ->assertSee('Enter a valid settlement or outcome date.')
            ->assertSee('Preserved settlement agreement.')
            ->assertSee('Preserved final resolution.')
            ->assertDontSee('name="remarks"', false)
            ->assertDontSee('Attempted new remarks.')
            ->assertSee('not-a-date');
        $this->assertDatabaseHas('resolutions', [
            'id' => $resolution->id,
            'final_resolution' => 'Original resolution.',
            'remarks' => 'Historical remarks.',
        ]);
        $this->assertSame('2026-12-10', $resolution->fresh()->settlement_date->toDateString());
    }

    public function test_duplicate_resolution_submission_does_not_create_duplicate_history(): void
    {
        $user = $this->administrator();
        $case = $this->createCase('Under Mediation');
        $payload = [
            'case_id' => $case->id,
            'final_resolution' => 'The parties agreed to settle.',
            'settlement_date' => '2026-12-10',
            'successful_settlement' => '1',
        ];

        $this->actingAs($user)->post(route('resolutions.store'), $payload)
            ->assertRedirect(route('cases.open', $case));
        $this->from(route('resolutions.create'))->post(route('resolutions.store'), $payload)
            ->assertRedirect(route('resolutions.create'))
            ->assertSessionHasErrors(['case_id' => 'This case already has a resolution. Edit its existing resolution instead.']);

        $this->assertDatabaseCount('resolutions', 1);
        $this->assertDatabaseCount('case_updates', 2);
    }

    public function test_resolution_details_display_saved_values(): void
    {
        $user = $this->administrator();
        $case = $this->createCase();
        $resolution = Resolution::create([
            'case_id' => $case->id,
            'final_resolution' => 'Recorded final resolution.',
            'settlement_date' => '2026-12-10',
            'successful_settlement' => true,
            'recorded_by' => $user->id,
        ]);

        $response = $this->actingAs($user)->get(route('resolutions.show', $resolution));

        $response->assertOk()
            ->assertSee('Recorded final resolution.')
            ->assertSee($case->case_number);
    }

    public function test_resolution_form_lists_only_eligible_cases_and_shows_their_status(): void
    {
        $user = $this->administrator();
        $eligibleCase = $this->createCase('Under Mediation');
        $ineligibleCase = $this->createCase('Received');

        $response = $this->actingAs($user)->get(route('resolutions.create'));

        $response->assertOk()
            ->assertSee($eligibleCase->case_number)
            ->assertSee('Current status: Under Mediation')
            ->assertDontSee($ineligibleCase->case_number);
    }

    public function test_resolution_records_page_hides_the_global_record_action(): void
    {
        $user = $this->administrator();

        $this->actingAs($user)->get(route('resolutions.index'))
            ->assertOk()
            ->assertDontSee('Record resolution</a>', false);
    }

    public function test_settlement_outcome_requires_a_date_and_does_not_write_partial_records(): void
    {
        $user = $this->administrator();
        $case = $this->createCase('Under Mediation');

        $response = $this->actingAs($user)->from(route('resolutions.create'))->post(route('resolutions.store'), [
            'case_id' => $case->id,
            'final_resolution' => 'The parties agreed to settle.',
            'successful_settlement' => '1',
        ]);

        $response->assertRedirect(route('resolutions.create'))
            ->assertSessionHasErrors(['settlement_date']);
        $this->assertDatabaseCount('resolutions', 0);
        $this->assertDatabaseCount('case_updates', 0);
    }

    private function administrator(): User
    {
        return User::factory()->create(['role' => 'Administrator', 'status' => 'Active']);
    }

    private function createCase(string $status = 'Received'): CaseModel
    {
        $complainant = Resident::create(['full_name' => 'Resolution Complainant', 'address' => 'Test address']);
        $category = CaseCategory::firstOrCreate(['name' => 'Resolution test category']);

        return CaseModel::create([
            'case_number' => 'BRJ-'.fake()->unique()->numerify('####-####'),
            'title' => 'Resolution test case',
            'complainant_id' => $complainant->id,
            'category_id' => $category->id,
            'status' => $status,
            'incident_date' => '2026-11-20',
            'complaint_date' => '2026-11-21',
            'incident_location' => 'Test location',
            'complaint_description' => 'Test complaint description',
        ]);
    }

    private function recordFinalConciliation(CaseModel $case): void
    {
        $case->mediationSessions()->create([
            'title' => 'Final conciliation hearing',
            'scheduled_at' => '2026-11-20 10:00:00',
            'status' => 'Under Conciliation',
        ]);
    }
}
