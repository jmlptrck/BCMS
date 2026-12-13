<?php

namespace Tests\Feature;

use App\Models\CaseCategory;
use App\Models\CaseModel;
use App\Models\Resident;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CaseAssessmentTest extends TestCase
{
    use RefreshDatabase;

    public function test_authorized_staff_can_record_an_accepted_assessment(): void
    {
        $user = User::factory()->create([
            'role' => 'Authorized Staff',
            'status' => 'Active',
        ]);
        $case = $this->createReceivedCase();

        $response = $this->actingAs($user)->post(route('cases.assessment.store', $case), [
            'eligible_for_kp' => '1',
            'proper_venue' => '1',
            'assessment_result' => 'Accepted for KP Proceedings',
            'assessment_date' => '2026-11-21',
            'remarks' => 'Accepted after initial review.',
        ]);

        $response->assertRedirect(route('cases.open', $case));
        $this->assertDatabaseHas('case_assessments', [
            'case_id' => $case->id,
            'assessment_result' => 'Accepted for KP Proceedings',
            'assessed_by' => $user->id,
            'remarks' => null,
        ]);
        $this->assertDatabaseHas('cases', [
            'id' => $case->id,
            'status' => 'Pending Mediation',
        ]);
        $this->assertDatabaseHas('case_updates', [
            'case_id' => $case->id,
            'type' => 'status',
            'message' => 'Case status changed from Received to Pending Mediation. Initial assessment recorded.',
        ]);
    }

    public function test_unprivileged_role_cannot_record_an_assessment(): void
    {
        $user = User::factory()->create([
            'role' => 'Lupon Member',
            'status' => 'Active',
        ]);
        $case = $this->createReceivedCase();

        $response = $this->actingAs($user)->post(route('cases.assessment.store', $case), [
            'eligible_for_kp' => '1',
            'proper_venue' => '1',
            'assessment_result' => 'Accepted for KP Proceedings',
            'assessment_date' => '2026-11-21',
        ]);

        $response->assertForbidden();
        $this->assertDatabaseMissing('case_assessments', ['case_id' => $case->id]);
    }

    public function test_assessment_result_must_be_a_supported_value(): void
    {
        $user = User::factory()->create([
            'role' => 'Authorized Staff',
            'status' => 'Active',
        ]);
        $case = $this->createReceivedCase();

        $response = $this->actingAs($user)->from(route('cases.show', $case))
            ->post(route('cases.assessment.store', $case), [
                'eligible_for_kp' => '1',
                'proper_venue' => '1',
                'assessment_result' => 'Automatically Settled',
                'assessment_date' => '2026-11-21',
            ]);

        $response->assertRedirect(route('cases.show', $case));
        $response->assertSessionHasErrors('assessment_result');
        $this->assertDatabaseMissing('case_assessments', ['case_id' => $case->id]);
    }

    public function test_assessment_cannot_reset_a_case_after_mediation_has_started(): void
    {
        $user = User::factory()->create([
            'role' => 'Authorized Staff',
            'status' => 'Active',
        ]);
        $case = $this->createReceivedCase();
        $case->update(['status' => 'Under Mediation']);

        $response = $this->actingAs($user)->post(route('cases.assessment.store', $case), [
            'eligible_for_kp' => '1',
            'proper_venue' => '1',
            'assessment_result' => 'Accepted for KP Proceedings',
            'assessment_date' => '2026-11-21',
        ]);

        $response->assertRedirect(route('cases.show', $case))
            ->assertSessionHas('error', 'An initial assessment cannot be recorded while this case is Under Mediation.');
        $this->assertDatabaseHas('cases', ['id' => $case->id, 'status' => 'Under Mediation']);
        $this->assertDatabaseCount('case_assessments', 0);
    }

    private function createReceivedCase(): CaseModel
    {
        $complainant = Resident::create([
            'full_name' => 'Test Complainant',
            'address' => 'Test Address',
        ]);
        $category = CaseCategory::create([
            'name' => 'Test Category',
        ]);

        return CaseModel::create([
            'case_number' => 'BRJ-2026-0001',
            'title' => 'Test Complaint',
            'complainant_id' => $complainant->id,
            'category_id' => $category->id,
            'status' => 'Received',
            'case_outcome' => 'Pending',
            'incident_date' => '2026-11-20',
            'complaint_date' => '2026-11-21',
            'received_at' => '2026-11-21 09:00:00',
            'incident_location' => 'Test Location',
            'complaint_description' => 'Test description',
        ]);
    }
}
