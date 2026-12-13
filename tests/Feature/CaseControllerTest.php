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

    public function test_registration_advances_past_highest_reference_including_archived_records(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 13));
        $category = $this->createCategory();
        $fields = ['category_id' => $category->id, 'complaint_date' => '2026-12-13', 'complaint_description' => 'Boundary dispute'];
        $highest = CaseModel::create($fields + ['case_number' => 'BRJ-2026-10000', 'title' => 'Historical case']);
        $highest->delete();
        CaseModel::create($fields + ['case_number' => 'BRJ-2026-9999', 'title' => 'Later import']);
        CaseModel::create($fields + ['case_number' => 'BRJ-2026-70000-LEGACY', 'title' => 'Legacy reference']);

        $this->actingAs(User::factory()->create(['role' => 'Administrator', 'status' => 'Active']))
            ->post(route('cases.store'), $fields + ['complainant_name' => 'A. Cruz', 'respondent_name' => 'B. Santos'])
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('cases', ['case_number' => 'BRJ-2026-10001', 'title' => 'A. Cruz vs. B. Santos']);
        $this->assertSoftDeleted($highest);
    }

    public function test_inactive_categories_are_only_accepted_when_retaining_a_cases_original_category(): void
    {
        $case = $this->createCaseWithRespondents();
        $case->category->update(['is_active' => false]);
        $other = CaseCategory::create(['name' => 'Another retired category', 'is_active' => false]);
        $data = ['complainant_name' => 'A. Cruz', 'respondent_name' => 'B. Santos', 'category_id' => $case->category_id,
            'complaint_date' => '2026-11-21', 'complaint_description' => 'Updated details'];

        $this->actingAs(User::factory()->create(['role' => 'Administrator', 'status' => 'Active']));
        $this->post(route('cases.store'), $data)->assertSessionHasErrors('category_id');
        $this->put(route('cases.update', $case), [...$data, 'category_id' => $other->id])->assertSessionHasErrors('category_id');
        $this->put(route('cases.update', $case), $data)->assertSessionHasNoErrors();
        $this->assertDatabaseCount('cases', 1);
        $this->assertSame('Updated details', $case->fresh()->complaint_description);
    }

    public function test_case_creation_generates_title_from_party_names_without_residents(): void
    {
        $user = User::factory()->create([
            'role' => 'Administrator',
            'status' => 'Active',
        ]);
        $complainant = $this->createResident('Test Complainant');
        $respondent = $this->createResident('Test Respondent');
        $category = $this->createCategory();

        $response = $this->actingAs($user)->post(route('cases.store'), [
            'complainant_name' => 'Manual Complainant',
            'respondent_name' => 'Manual Respondent',
            'category_id' => $category->id,
            'complaint_date' => '2026-11-21',
            'complaint_description' => 'Test complaint description',
        ]);

        $case = CaseModel::query()->sole();

        $response->assertRedirect(route('cases.open', $case));
        $this->assertSame('Manual Complainant', $case->complainant_display_name);
        $this->assertSame('Manual Respondent', $case->respondent_display_name);
        $this->assertSame('Manual Complainant vs. Manual Respondent', $case->title);
        $this->assertNull($case->incident_date);
        $this->assertNull($case->incident_location);
        $this->assertNull($case->supporting_document_path);
        $this->assertNull($case->complainant_id);
        $this->assertDatabaseCount('case_respondents', 0);

        $this->get(route('cases.show', $case))
            ->assertOk()
            ->assertSee($case->case_number)
            ->assertDontSee('awaiting captain approval')
            ->assertSee('tab-hearings', false)
            ->assertSee('tab-resolution', false)
            ->assertSee('tab-referral', false)
            ->assertSee('tab-documents', false);

        $this->get(route('cases.index', ['search' => $case->title]))
            ->assertOk()
            ->assertSee($case->title);
    }

    public function test_case_creation_does_not_require_removed_registration_fields(): void
    {
        $user = User::factory()->create(['role' => 'Administrator', 'status' => 'Active']);
        $category = $this->createCategory();

        $this->actingAs($user)->post(route('cases.store'), [
            'complainant_name' => 'Complainant',
            'respondent_name' => 'Respondent',
            'category_id' => $category->id,
            'complaint_date' => '2026-11-21',
            'complaint_description' => 'The complaint has no incident location yet.',
        ])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('cases', [
            'title' => 'Complainant vs. Respondent',
            'incident_date' => null,
            'incident_location' => null,
            'supporting_document_path' => null,
        ]);
    }

    public function test_cases_can_be_filtered_by_status_instead_of_category(): void
    {
        $user = User::factory()->create(['role' => 'Administrator', 'status' => 'Active']);
        $receivedCase = $this->createCaseWithRespondents();
        $settledCase = CaseModel::create([
            'case_number' => 'BRJ-2026-0002',
            'title' => 'Settled status test case',
            'category_id' => $receivedCase->category_id,
            'complaint_date' => '2026-11-21',
            'complaint_description' => 'Settled complaint details',
            'status' => 'Settled',
        ]);

        $response = $this->actingAs($user)->get(route('cases.index', [
            'scope' => 'all',
            'status' => 'Settled',
        ]));

        $response->assertOk()
            ->assertSee('All statuses')
            ->assertSee('name="status"', false)
            ->assertSee('Settled status test case')
            ->assertDontSee($receivedCase->title)
            ->assertDontSee('name="category_id"', false);

        $this->assertSame('Settled', $settledCase->fresh()->status);
    }

    public function test_case_registration_does_not_expose_or_require_date_received_and_keeps_party_addresses_optional(): void
    {
        $user = User::factory()->create(['role' => 'Administrator', 'status' => 'Active']);
        $category = $this->createCategory();

        $this->actingAs($user)->get(route('cases.create'))
            ->assertOk()
            ->assertSee('Requested relief or desired action')
            ->assertSee('(optional)')
            ->assertSee('data-generated-case-title', false)
            ->assertSee('readonly', false)
            ->assertDontSee('Incident date')
            ->assertDontSee('Incident location')
            ->assertDontSee('name="supporting_document"', false)
            ->assertDontSee('name="received_at"', false)
            ->assertDontSee('Representative or capacity')
            ->assertSee('Address or Purok');

        $this->actingAs($user)->post(route('cases.store'), [
            'complainant_name' => 'Fictional Complainant',
            'respondent_name' => 'Fictional Respondent',
            'category_id' => $category->id,
            'complaint_date' => '2026-11-21',
            'complaint_description' => 'A fictional complaint for regression coverage.',
            'received_at' => 'not-a-date',
        ])->assertSessionHasNoErrors();

        $case = CaseModel::query()->where('title', 'Fictional Complainant vs. Fictional Respondent')->sole();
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
            ->assertSee('name="respondent_name"', false)
            ->assertSee('data-generated-case-title', false)
            ->assertSee('readonly', false);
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
            'title' => 'Manually edited title is ignored',
            'complainant_name' => 'Corrected Complainant',
            'respondent_name' => 'Corrected Respondent',
            'complainants' => [['full_name' => 'Additional Complainant']],
            'respondents' => [['full_name' => 'Additional Respondent']],
            'category_id' => $case->category_id,
            'incident_date' => '2026-11-20',
            'complaint_date' => '2026-11-21',
            'incident_location' => $case->incident_location,
            'complaint_description' => $case->complaint_description,
        ]);

        $response->assertRedirect(route('cases.show', $case));
        $this->get(route('cases.show', $case))->assertOk()->assertSee('Case updated successfully.');
        $this->assertSame('Corrected Respondent, Additional Respondent', $case->fresh()->respondent_display_name);
        $this->assertSame('Corrected Complainant, Additional Complainant vs. Corrected Respondent, Additional Respondent', $case->fresh()->title);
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
