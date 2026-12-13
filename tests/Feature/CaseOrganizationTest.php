<?php

namespace Tests\Feature;

use App\Models\CaseCategory;
use App\Models\CaseModel;
use App\Models\Label;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CaseOrganizationTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private CaseCategory $category;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create(['role' => 'Administrator', 'status' => 'Active']);
        $this->category = CaseCategory::create(['name' => 'Organization test category']);
        $this->actingAs($this->user);
    }

    public function test_case_page_handles_an_empty_register_and_label_lifecycle(): void
    {
        $this->get(route('cases.index'))->assertOk()->assertSee('No cases found in this section.');

        $this->post(route('labels.store'), ['name' => 'Priority', 'color' => '#EF4444'])->assertSessionHasNoErrors();
        $label = Label::sole();
        $this->patch(route('labels.update', $label), ['name' => 'Urgent', 'color' => '#DC2626'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('label_audits', ['action' => 'updated', 'label_name' => 'Urgent']);
        $this->delete(route('labels.destroy', $label->fresh()))->assertSessionHasNoErrors();
        $this->assertDatabaseCount('cases', 0);
    }

    public function test_multiple_labels_can_be_applied_and_removed_in_bulk(): void
    {
        $first = $this->case('BRJ-TEST-0001');
        $second = $this->case('BRJ-TEST-0002');
        $firstLabel = Label::create(['name' => 'Priority', 'color' => '#EF4444', 'created_by' => $this->user->id]);
        $secondLabel = Label::create(['name' => 'Follow up', 'color' => '#2563EB', 'created_by' => $this->user->id]);

        $this->post(route('cases.bulk-labels'), ['case_ids' => [$first->id, $second->id], 'label_ids' => [$firstLabel->id, $secondLabel->id], 'action' => 'apply'])->assertSessionHasNoErrors();
        $this->assertDatabaseCount('case_labels', 4);
        $this->post(route('cases.bulk-labels'), ['case_ids' => [$first->id], 'label_ids' => [$firstLabel->id], 'action' => 'remove'])->assertSessionHasNoErrors();
        $this->assertDatabaseMissing('case_labels', ['case_id' => $first->id, 'label_id' => $firstLabel->id]);
        $this->assertDatabaseHas('case_labels', ['case_id' => $second->id, 'label_id' => $secondLabel->id]);
    }

    public function test_bulk_case_label_controls_use_one_dropdown_for_both_actions(): void
    {
        $this->case('BRJ-LABEL-0001');
        Label::create(['name' => 'Priority', 'color' => '#EF4444', 'created_by' => $this->user->id]);

        $response = $this->get(route('cases.index'));

        $response->assertOk()
            ->assertSee('data-label-dropdown-summary', false)
            ->assertSee('name="label_ids[]"', false)
            ->assertSee('name="action" value="apply"', false)
            ->assertSee('name="action" value="remove"', false);
        $this->assertSame(1, substr_count($response->getContent(), 'data-label-dropdown-summary'));
        $this->assertSame(0, substr_count($response->getContent(), 'name="label_ids[]" multiple'));
    }

    public function test_case_pagination_keeps_filters_and_limits_each_page_to_five_records(): void
    {
        $label = Label::create(['name' => 'Priority', 'color' => '#EF4444', 'created_by' => $this->user->id]);
        for ($number = 1; $number <= 6; $number++) {
            $case = $this->case(sprintf('BRJ-PAGE-%04d', $number));
            $case->labels()->attach($label);
        }

        $response = $this->get(route('cases.index', ['scope' => 'active', 'search' => 'BRJ-PAGE', 'category_id' => $this->category->id, 'label_id' => $label->id, 'page' => 2]));

        $response->assertOk()
            ->assertViewHas('cases', fn ($cases) => $cases->total() === 6 && $cases->count() === 1 && $cases->perPage() === 5 && $cases->currentPage() === 2)
            ->assertSee('6–6 of 6')
            ->assertSee('2/2')
            ->assertSee('search=BRJ-PAGE', false)
            ->assertSee('category_id='.$this->category->id, false)
            ->assertSee('label_id='.$label->id, false);
    }

    public function test_label_creation_rejects_a_duplicate_name_with_surrounding_spaces(): void
    {
        Label::create(['name' => 'Priority', 'color' => '#DC2626', 'created_by' => $this->user->id]);

        $this->post(route('labels.store'), ['name' => '  priority  ', 'color' => '#800020'])
            ->assertSessionHasErrors('name');

        $this->assertDatabaseCount('labels', 1);
    }

    public function test_sections_archive_and_restore_preserve_official_status(): void
    {
        $active = $this->case('BRJ-TEST-0003', ['status' => 'Received']);
        $resolved = $this->case('BRJ-TEST-0004', ['status' => 'Closed', 'closed_at' => now(), 'case_outcome' => 'Unresolved']);

        $this->get(route('cases.index'))->assertViewHas('scope', 'active')->assertViewHas('cases', fn ($cases) => $cases->total() === 1);
        $this->get(route('cases.index', ['scope' => 'resolved']))->assertViewHas('cases', fn ($cases) => $cases->total() === 1);
        $this->post(route('cases.archive', $resolved))->assertSessionHasNoErrors();
        $this->assertDatabaseHas('cases', ['id' => $resolved->id, 'status' => 'Closed', 'archived_by' => $this->user->id]);
        $this->get(route('cases.index', ['scope' => 'archived']))->assertViewHas('cases', fn ($cases) => $cases->total() === 1);
        $this->post(route('cases.restore', $resolved->fresh()))->assertSessionHasNoErrors();
        $this->assertDatabaseHas('cases', ['id' => $resolved->id, 'status' => 'Closed', 'archived_at' => null]);
        $this->assertDatabaseHas('cases', ['id' => $active->id, 'archived_at' => null]);
    }

    public function test_archive_is_blocked_for_a_case_with_pending_procedures(): void
    {
        $case = $this->case('BRJ-TEST-0005');
        $this->post(route('cases.archive', $case))->assertSessionHas('error');
        $this->assertDatabaseHas('cases', ['id' => $case->id, 'archived_at' => null]);
    }

    private function case(string $number, array $overrides = []): CaseModel
    {
        return CaseModel::create(array_merge([
            'case_number' => $number,
            'title' => 'Organization test case',
            'category_id' => $this->category->id,
            'status' => 'Received',
            'incident_date' => '2026-01-01',
            'complaint_date' => '2026-01-02',
            'incident_location' => 'Barangay Hall',
            'complaint_description' => 'Test complaint',
            'complainant_name' => 'Test Complainant',
            'respondent_name' => 'Test Respondent',
            'created_by' => $this->user->id,
            'received_at' => now(),
        ], $overrides));
    }
}
