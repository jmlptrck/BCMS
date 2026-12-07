<?php

namespace Tests\Feature;

use App\Models\CaseCategory;
use App\Models\CaseModel;
use App\Models\Resident;
use App\Models\User;
use Database\Seeders\CaseCategorySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CaseCategoryControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_category_list_links_to_the_rest_of_the_catalog(): void
    {
        $this->seed(CaseCategorySeeder::class);
        $this->actingAs($this->administrator());

        $this->get(route('categories.index'))->assertOk()
            ->assertSee('Noise Complaint')
            ->assertSee(route('categories.index', ['page' => 2]), false);
        $this->get(route('categories.index', ['page' => 2]))->assertOk()
            ->assertSee('Animal Nuisance')
            ->assertSee('Reports of roaming pets or livestock, persistent barking, animal waste, or damage caused by animals.');
    }

    public function test_category_can_be_created_and_updated_with_success_feedback(): void
    {
        $user = $this->administrator();

        $response = $this->actingAs($user)->post(route('categories.store'), [
            'name' => 'New category',
            'description' => 'Initial description',
            'sort_order' => 3,
            'is_active' => '1',
        ]);

        $category = CaseCategory::query()->sole();
        $response->assertRedirect(route('categories.index'))
            ->assertSessionHas('success', 'Case category added.');
        $this->assertDatabaseHas('case_categories', [
            'id' => $category->id,
            'name' => 'New category',
            'is_active' => 1,
        ]);

        $response = $this->actingAs($user)->put(route('categories.update', $category), [
            'name' => 'Updated category',
            'description' => 'Updated description',
            'sort_order' => 4,
            'is_active' => '0',
        ]);

        $response->assertRedirect(route('categories.index'))
            ->assertSessionHas('success', 'Case category updated.');
        $this->assertDatabaseHas('case_categories', [
            'id' => $category->id,
            'name' => 'Updated category',
            'is_active' => 0,
        ]);
    }

    public function test_duplicate_category_name_is_rejected_and_old_input_is_retained(): void
    {
        $user = $this->administrator();
        CaseCategory::create(['name' => 'Existing category']);

        $response = $this->actingAs($user)->from(route('categories.create'))->post(route('categories.store'), [
            'name' => 'Existing category',
            'is_active' => '1',
        ]);

        $response->assertRedirect(route('categories.create'))
            ->assertSessionHasErrors('name');

        $form = $this->get(route('categories.create'));
        $form->assertOk()
            ->assertSee('value="Existing category"', false);
    }

    public function test_category_linked_to_a_complaint_cannot_be_deleted(): void
    {
        $user = $this->administrator();
        $category = CaseCategory::create(['name' => 'In-use category']);
        $complainant = Resident::create(['full_name' => 'Category Complainant', 'address' => 'Test address']);
        $case = CaseModel::create([
            'case_number' => 'BRJ-CAT-0001',
            'title' => 'Linked complaint',
            'complainant_id' => $complainant->id,
            'category_id' => $category->id,
            'incident_date' => '2026-11-20',
            'complaint_date' => '2026-11-21',
            'incident_location' => 'Test location',
            'complaint_description' => 'Test complaint description',
        ]);

        $response = $this->actingAs($user)->delete(route('categories.destroy', $category));

        $response->assertRedirect(route('categories.index'))
            ->assertSessionHas('error');
        $this->assertDatabaseHas('case_categories', ['id' => $category->id]);
        $this->assertDatabaseHas('cases', ['id' => $case->id]);
    }

    public function test_unused_category_can_be_deleted(): void
    {
        $user = $this->administrator();
        $category = CaseCategory::create(['name' => 'Unused category']);

        $response = $this->actingAs($user)->delete(route('categories.destroy', $category));

        $response->assertRedirect(route('categories.index'))
            ->assertSessionHas('success', 'Case category removed.');
        $this->assertDatabaseMissing('case_categories', ['id' => $category->id]);
    }

    private function administrator(): User
    {
        return User::factory()->create(['role' => 'Administrator', 'status' => 'Active']);
    }
}
