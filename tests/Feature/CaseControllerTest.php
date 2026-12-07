<?php

namespace Tests\Feature;

use App\Models\CaseCategory;
use App\Models\CaseModel;
use App\Models\Resident;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CaseControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_case_creation_saves_manual_names_without_residents(): void
    {
        $user = User::factory()->create([
            'role' => 'Administrator',
            'status' => 'Active',
        ]);
        $complainant = $this->createResident('Test Complainant');
        $respondent = $this->createResident('Test Respondent');
        $category = $this->createCategory();

        $response = $this->actingAs($user)->post(route('cases.store'), [
            'title' => 'Test complaint',
            'complainant_name' => 'Manual Complainant',
            'respondent_name' => 'Manual Respondent',
            'category_id' => $category->id,
            'incident_date' => '2026-11-20',
            'complaint_date' => '2026-11-21',
            'incident_location' => 'Test location',
            'complaint_description' => 'Test complaint description',
        ]);

        $case = CaseModel::query()->sole();

        $response->assertRedirect(route('cases.show', $case));
        $this->assertSame('Manual Complainant', $case->complainant_display_name);
        $this->assertSame('Manual Respondent', $case->respondent_display_name);
        $this->assertNull($case->complainant_id);
        $this->assertDatabaseCount('case_respondents', 0);

        $this->get(route('cases.show', $case))
            ->assertOk()
            ->assertSee($case->case_number)
            ->assertSee(CaseModel::AWAITING_APPROVAL_MESSAGE)
            ->assertDontSee('tab-hearings', false)
            ->assertDontSee('tab-resolution', false)
            ->assertDontSee('tab-referral', false)
            ->assertDontSee('tab-documents', false);
    }

    public function test_case_creation_allows_an_optional_incident_location(): void
    {
        $user = User::factory()->create(['role' => 'Administrator', 'status' => 'Active']);
        $category = $this->createCategory();

        $this->actingAs($user)->post(route('cases.store'), [
            'title' => 'Location-free complaint',
            'complainant_name' => 'Complainant',
            'respondent_name' => 'Respondent',
            'category_id' => $category->id,
            'incident_date' => '2026-11-20',
            'complaint_date' => '2026-11-21',
            'complaint_description' => 'The complaint has no incident location yet.',
        ])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('cases', [
            'title' => 'Location-free complaint',
            'incident_location' => null,
        ]);
    }

    public function test_case_registration_does_not_expose_or_require_date_received_and_keeps_party_addresses_optional(): void
    {
        $user = User::factory()->create(['role' => 'Administrator', 'status' => 'Active']);
        $category = $this->createCategory();

        $this->actingAs($user)->get(route('cases.create'))
            ->assertOk()
            ->assertDontSee('name="received_at"', false)
            ->assertDontSee('Representative or capacity')
            ->assertSee('Address or Purok');

        $this->actingAs($user)->post(route('cases.store'), [
            'title' => 'Parties without addresses',
            'complainant_name' => 'Fictional Complainant',
            'respondent_name' => 'Fictional Respondent',
            'category_id' => $category->id,
            'incident_date' => '2026-11-20',
            'complaint_date' => '2026-11-21',
            'complaint_description' => 'A fictional complaint for regression coverage.',
            'received_at' => 'not-a-date',
        ])->assertSessionHasNoErrors();

        $case = CaseModel::query()->where('title', 'Parties without addresses')->sole();
        $this->assertDatabaseHas('case_parties', ['case_id' => $case->id, 'role' => 'complainant', 'address' => null]);
        $this->assertDatabaseHas('case_parties', ['case_id' => $case->id, 'role' => 'respondent', 'address' => null]);
    }

    public function test_case_list_loads_cases_with_respondents(): void
    {
        $user = User::factory()->create([
            'role' => 'Administrator',
            'status' => 'Active',
        ]);
        $case = $this->createCaseWithRespondents();

        $response = $this->actingAs($user)->get(route('cases.index'));

        $response->assertOk()
            ->assertSee($case->case_number);
    }

    public function test_case_details_render_respondents(): void
    {
        $user = User::factory()->create([
            'role' => 'Administrator',
            'status' => 'Active',
        ]);
        $case = $this->createCaseWithRespondents();

        $response = $this->actingAs($user)->get(route('cases.show', $case));

        $response->assertOk()
            ->assertSee($case->case_number)
            ->assertSee('Test Respondent');
    }

    public function test_case_details_render_compact_workspace_with_tabs_and_procedure_progress(): void
    {
        $user = User::factory()->create([
            'role' => 'Administrator',
            'status' => 'Active',
        ]);
        $case = $this->createCaseWithRespondents();

        $response = $this->actingAs($user)->get(route('cases.show', $case));

        $response->assertOk()
            ->assertSee('Recommended next action')
            ->assertSee('Received')
            ->assertSee('Case procedure progress')
            ->assertSee('Case information')
            ->assertSee('tab-hearings', false)
            ->assertSee('tab-resolution', false)
            ->assertSee('tab-referral', false)
            ->assertSee('tab-history', false)
            ->assertSee('No hearings scheduled.');
    }

    public function test_case_details_do_not_render_manual_status_controls(): void
    {
        $user = User::factory()->create([
            'role' => 'Administrator',
            'status' => 'Active',
        ]);
        $case = $this->createCaseWithRespondents();

        $response = $this->actingAs($user)->get(route('cases.show', $case));

        $response->assertOk()
            ->assertDontSee('name="status"', false)
            ->assertDontSee('Update status');
    }

    public function test_case_edit_form_marks_existing_respondents(): void
    {
        $user = User::factory()->create([
            'role' => 'Administrator',
            'status' => 'Active',
        ]);
        $case = $this->createCaseWithRespondents();

        $response = $this->actingAs($user)->get(route('cases.edit', $case));

        $response->assertOk()
            ->assertSee('Test Respondent')
            ->assertSee('name="respondent_name"', false);
    }

    public function test_case_update_corrects_names_and_preserves_legacy_links(): void
    {
        $user = User::factory()->create([
            'role' => 'Administrator',
            'status' => 'Active',
        ]);
        $case = $this->createCaseWithRespondents();
        $previousRespondentId = DB::table('case_respondents')
            ->where('case_id', $case->id)
            ->value('resident_id');
        $replacementRespondent = $this->createResident('Replacement Respondent');

        $response = $this->actingAs($user)->put(route('cases.update', $case), [
            'title' => $case->title,
            'complainant_name' => 'Corrected Complainant',
            'respondent_name' => 'Corrected Respondent',
            'category_id' => $case->category_id,
            'incident_date' => '2026-11-20',
            'complaint_date' => '2026-11-21',
            'incident_location' => $case->incident_location,
            'complaint_description' => $case->complaint_description,
        ]);

        $response->assertRedirect(route('cases.show', $case));
        $this->assertSame('Corrected Respondent', $case->fresh()->respondent_display_name);
        $this->assertDatabaseHas('case_respondents', ['case_id' => $case->id, 'resident_id' => $previousRespondentId]);
    }

    private function createResident(string $fullName): Resident
    {
        return Resident::create([
            'full_name' => $fullName,
            'address' => 'Test address',
        ]);
    }

    private function createCategory(): CaseCategory
    {
        return CaseCategory::create(['name' => 'Test category']);
    }

    private function createCaseWithRespondents(): CaseModel
    {
        $complainant = $this->createResident('Test Complainant');
        $respondent = $this->createResident('Test Respondent');
        $category = $this->createCategory();
        $case = CaseModel::create([
            'case_number' => 'BRJ-2026-0001',
            'title' => 'Test complaint',
            'complainant_id' => $complainant->id,
            'category_id' => $category->id,
            'incident_date' => '2026-11-20',
            'complaint_date' => '2026-11-21',
            'incident_location' => 'Test location',
            'complaint_description' => 'Test complaint description',
        ]);

        DB::table('case_respondents')->insert([
            'case_id' => $case->id,
            'resident_id' => $respondent->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $case;
    }
}
