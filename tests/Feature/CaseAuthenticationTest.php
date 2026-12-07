<?php

namespace Tests\Feature;

use App\Models\CaseCategory;
use App\Models\CaseModel;
use App\Models\CaseUpdate;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class CaseAuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_secretary_enters_a_complaint_and_captain_authenticates_its_saved_revision(): void
    {
        $secretary = $this->user('Barangay Secretary');
        $captain = $this->user('Barangay Captain');
        $case = $this->registerCase($secretary);
        $update = $case->latestReviewableUpdate;

        $this->get(route('cases.show', $case))
            ->assertOk()->assertSee('Awaiting authentication')->assertDontSee('Authenticate case changes');

        $this->actingAs($captain)->get(route('cases.authentication.index'))
            ->assertOk()->assertSee($case->case_number)->assertSee($secretary->name);
        $this->get(route('cases.index'))->assertOk()->assertSee('Register case');
        $this->get(route('resolutions.index'))->assertOk()->assertDontSee('Record resolution');
        $this->get(route('cases.show', $case))->assertOk()->assertSee('Authenticate case changes');
        $this->get(route('cases.create'))->assertOk();
        $this->get(route('cases.edit', $case))->assertForbidden();
        $this->get(route('hearings.create'))->assertForbidden();
        $this->post(route('resolutions.store'))->assertForbidden();

        $this->post(route('cases.authentication.store', $case), [
            'update_id' => $update->id,
            'decision' => 'authenticate',
        ])->assertRedirect(route('cases.show', $case).'#case-authentication');

        $this->assertDatabaseHas('case_updates', [
            'case_id' => $case->id,
            'user_id' => $captain->id,
            'type' => CaseUpdate::AUTHENTICATED,
            'requires_captain_review' => false,
            'reviewed_through_update_id' => $update->id,
        ]);
        $this->get(route('cases.show', $case))->assertOk()->assertSee('Authenticated')->assertSee($captain->name);
        $this->get(route('cases.authentication.index'))->assertOk()->assertDontSee($case->case_number);
        $this->postJson(route('cases.authentication.store', $case), [
            'update_id' => $update->id,
            'decision' => 'authenticate',
        ])->assertUnprocessable()->assertJsonValidationErrors('authentication');

        $case->updates()->create(['user_id' => $secretary->id, 'type' => 'label', 'message' => 'Label added']);
        $this->get(route('cases.authentication.index'))->assertOk()->assertDontSee($case->case_number);
        $case->updates()->create(['user_id' => $secretary->id, 'type' => 'hearing', 'message' => 'Hearing updated']);
        $this->get(route('cases.authentication.index'))->assertOk()->assertSee($case->case_number);
    }

    public function test_return_requires_a_reason_and_a_correction_requeues_the_case(): void
    {
        $secretary = $this->user('Barangay Secretary');
        $captain = $this->user('Barangay Captain');
        $case = $this->registerCase($secretary);
        $reviewRoute = route('cases.authentication.store', $case);
        $originalUpdate = $case->latestReviewableUpdate;

        $this->actingAs($captain)->postJson($reviewRoute, [
            'update_id' => $originalUpdate->id, 'decision' => 'return', 'reason' => ' ',
        ])->assertUnprocessable()->assertJsonValidationErrors('reason');

        $this->post($reviewRoute, [
            'update_id' => $originalUpdate->id, 'decision' => 'return', 'reason' => 'Correct the incident location.',
        ])->assertRedirect();
        $this->get(route('cases.authentication.index'))->assertOk()->assertDontSee($case->case_number);
        $this->actingAs($secretary)->get(route('cases.authentication.index', ['state' => 'returned']))
            ->assertOk()->assertSee($case->case_number)->assertSee($captain->name);
        $this->get(route('cases.show', $case))->assertOk()->assertSee('Correct the incident location.');

        $this->put(route('cases.update', $case), [
            ...$this->complaintData($case->category_id),
            'incident_location' => 'Updated incident location',
        ])->assertRedirect(route('cases.show', $case));

        $this->get(route('cases.authentication.index', ['state' => 'returned']))
            ->assertOk()->assertDontSee($case->case_number);
        $this->get(route('cases.authentication.index'))->assertOk()->assertSee($case->case_number);
        $this->actingAs($captain)->postJson($reviewRoute, [
            'update_id' => $originalUpdate->id, 'decision' => 'authenticate',
        ])->assertUnprocessable()->assertJsonValidationErrors('authentication');
        $this->post($reviewRoute, [
            'update_id' => $case->fresh()->latestReviewableUpdate->id, 'decision' => 'authenticate',
        ])->assertRedirect();
    }

    #[TestWith(['Administrator', 'Active'])]
    #[TestWith(['Barangay Secretary', 'Active'])]
    #[TestWith(['Barangay Captain', 'Inactive'])]
    public function test_only_an_active_captain_can_decide_on_a_case(string $role, string $status): void
    {
        $case = $this->registerCase($this->user('Barangay Secretary'));

        $this->actingAs($this->user($role, $status))->post(route('cases.authentication.store', $case), [
            'update_id' => $case->latestReviewableUpdate->id,
            'decision' => 'authenticate',
        ])->assertForbidden();
        $this->assertDatabaseMissing('case_updates', ['case_id' => $case->id, 'type' => CaseUpdate::AUTHENTICATED]);
    }

    public function test_a_captain_cannot_authenticate_another_users_latest_edit_when_the_case_has_unreviewed_changes_the_captain_entered(): void
    {
        $originalSecretary = $this->user('Barangay Secretary');
        $case = $this->registerCase($originalSecretary);
        $case->updates()->create(['user_id' => $this->user('Barangay Secretary')->id, 'type' => 'case', 'message' => 'Complaint updated']);
        $originalSecretary->update(['role' => 'Barangay Captain']);

        $this->actingAs($originalSecretary)->postJson(route('cases.authentication.store', $case), [
            'update_id' => $case->latestReviewableUpdate->id,
            'decision' => 'authenticate',
        ])->assertUnprocessable()->assertJsonValidationErrors('authentication');
    }

    public function test_legacy_activity_does_not_enter_the_queue(): void
    {
        $secretary = $this->user('Barangay Secretary');
        $case = $this->registerCase($secretary);
        DB::table('case_updates')->where('case_id', $case->id)->update(['requires_captain_review' => false]);

        $this->get(route('cases.authentication.index'))->assertOk()->assertDontSee($case->case_number);
        $this->get(route('cases.show', $case))->assertOk()->assertDontSee('Awaiting authentication');
    }

    public function test_returned_closed_case_can_be_resubmitted_with_a_correction_note(): void
    {
        $secretary = $this->user('Barangay Secretary');
        $captain = $this->user('Barangay Captain');
        $case = $this->registerCase($secretary);
        $case->update(['status' => 'Closed', 'closed_at' => now(), 'closure_reason' => 'Original closure record']);
        $closedUpdate = $case->updates()->create(['user_id' => $secretary->id, 'type' => 'closure', 'message' => 'Case closed']);
        $reviewRoute = route('cases.authentication.store', $case);
        $correctionRoute = route('cases.authentication.correction', $case);
        $correction = ['update_id' => $closedUpdate->id, 'correction' => 'Clarification for the closed record.'];

        $this->postJson($correctionRoute, $correction)->assertUnprocessable()->assertJsonValidationErrors('authentication');
        $this->actingAs($captain)->post($reviewRoute, [
            'update_id' => $closedUpdate->id, 'decision' => 'return', 'reason' => 'Clarify the closure record.',
        ])->assertRedirect();
        $this->post($correctionRoute, $correction)->assertForbidden();

        $this->actingAs($secretary)->get(route('cases.show', $case))
            ->assertOk()->assertSee('Resubmit for authentication');
        $this->post($correctionRoute, $correction)->assertRedirect();
        $this->postJson($correctionRoute, $correction)->assertUnprocessable()->assertJsonValidationErrors('authentication');

        $this->assertDatabaseHas('cases', ['id' => $case->id, 'status' => 'Closed', 'closure_reason' => 'Original closure record']);
        $this->actingAs($captain)->get(route('cases.authentication.index'))->assertOk()->assertSee($case->case_number);
        $this->get(route('cases.show', $case))->assertOk()->assertSee('Clarification for the closed record.');
        $this->post($reviewRoute, [
            'update_id' => $case->fresh()->latestReviewableUpdate->id, 'decision' => 'authenticate',
        ])->assertRedirect();
    }

    private function user(string $role, string $status = 'Active'): User
    {
        return User::factory()->create(['role' => $role, 'status' => $status]);
    }

    private function registerCase(User $secretary): CaseModel
    {
        $category = CaseCategory::create(['name' => 'Property dispute', 'is_active' => true]);
        $this->actingAs($secretary)->post(route('cases.store'), $this->complaintData($category->id))
            ->assertRedirect();

        $case = CaseModel::query()->sole();
        $case->forceFill(['approval_status' => null])->save();

        return $case;
    }

    /** @return array<string, int|string> */
    private function complaintData(int $category): array
    {
        return [
            'title' => 'Boundary complaint',
            'complainant_name' => 'Test Complainant',
            'respondent_name' => 'Test Respondent',
            'category_id' => $category,
            'incident_date' => '2026-09-01',
            'complaint_date' => '2026-09-02',
            'complaint_description' => 'Recorded complaint for review.',
        ];
    }
}
