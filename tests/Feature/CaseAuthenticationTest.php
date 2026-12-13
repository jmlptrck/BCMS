<?php

namespace Tests\Feature;

use App\Models\CaseCategory;
use App\Models\CaseModel;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CaseAuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_secretary_can_register_and_edit_a_case_without_separate_authentication(): void
    {
        $secretary = User::factory()->create(['role' => 'Barangay Secretary', 'status' => 'Active']);
        $category = CaseCategory::create(['name' => 'Property dispute', 'is_active' => true]);
        $complaint = [
            'title' => 'Boundary complaint',
            'complainant_name' => 'Test Complainant',
            'respondent_name' => 'Test Respondent',
            'category_id' => $category->id,
            'incident_date' => '2026-09-01',
            'complaint_date' => '2026-09-02',
            'complaint_description' => 'Recorded complaint for processing.',
        ];

        $this->actingAs($secretary)->post(route('cases.store'), $complaint)
            ->assertRedirect(route('cases.open', CaseModel::query()->sole()));

        $case = CaseModel::query()->sole();
        $this->assertNull($case->approval_status);
        $this->assertSame('Received', $case->status);

        $this->put(route('cases.update', $case), [...$complaint, 'complainant_name' => 'Updated Complainant'])
            ->assertRedirect(route('cases.show', $case));

        $this->assertSame('Updated Complainant vs. Test Respondent', $case->fresh()->title);
        $this->get(route('cases.show', $case))->assertOk()->assertDontSee('authentication');
    }

    public function test_case_authentication_endpoints_are_removed(): void
    {
        $secretary = User::factory()->create(['role' => 'Barangay Secretary', 'status' => 'Active']);
        $category = CaseCategory::create(['name' => 'Property dispute', 'is_active' => true]);
        $case = CaseModel::create([
            'case_number' => 'BRJ-2026-0001',
            'title' => 'Boundary complaint',
            'category_id' => $category->id,
            'status' => 'Received',
            'incident_date' => '2026-09-01',
            'complaint_date' => '2026-09-02',
            'complaint_description' => 'Recorded complaint for processing.',
        ]);

        $this->actingAs($secretary)->get('/cases/authentication')->assertNotFound();
        $this->post("/cases/{$case->id}/authentication", [
            'update_id' => 1,
            'decision' => 'authenticate',
        ])->assertNotFound();
        $this->post("/cases/{$case->id}/authentication/complaint", [
            'decision' => 'accept',
            'confirmed' => 1,
        ])->assertNotFound();
    }
}
