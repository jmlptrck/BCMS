<?php

namespace Tests\Feature;

use App\Models\CaseCategory;
use App\Models\CaseModel;
use Database\Seeders\CaseCategorySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CaseCategorySeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_existing_category_descriptions_are_filled_without_changing_case_links_or_settings(): void
    {
        $domestic = CaseCategory::create([
            'name' => 'Domestic Dispute',
            'description' => 'Default case category for barangay operations.',
            'is_active' => false,
            'sort_order' => 25,
        ]);
        $land = CaseCategory::create(['name' => 'Land Dispute']);
        $boundary = CaseCategory::create(['name' => 'Boundary Dispute', 'description' => 'Locally maintained description.']);
        $case = CaseModel::create([
            'case_number' => 'BRJ-CAT-TEST',
            'title' => 'Linked complaint',
            'complainant_name' => 'Test complainant',
            'respondent_name' => 'Test respondent',
            'category_id' => $domestic->id,
            'incident_date' => '2026-11-20',
            'complaint_date' => '2026-11-21',
            'incident_location' => 'Test location',
            'complaint_description' => 'Test complaint description',
        ]);

        $this->seed(CaseCategorySeeder::class);

        $this->assertDatabaseHas('case_categories', [
            'id' => $domestic->id,
            'description' => config('barangay.default_categories.Domestic Dispute'),
            'is_active' => 0,
            'sort_order' => 25,
        ]);
        $this->assertDatabaseHas('case_categories', ['id' => $land->id, 'description' => config('barangay.default_categories.Land Dispute')]);
        $this->assertDatabaseHas('case_categories', ['id' => $boundary->id, 'description' => 'Locally maintained description.']);
        $this->assertDatabaseHas('cases', ['id' => $case->id, 'category_id' => $domestic->id]);
    }

    public function test_reseeding_adds_the_catalog_once_and_keeps_local_categories(): void
    {
        $local = CaseCategory::create(['name' => 'Locally defined category', 'description' => 'Local description.', 'sort_order' => 30]);

        $this->seed(CaseCategorySeeder::class);
        $originalNoise = CaseCategory::where('name', 'Noise Complaint')->sole();
        $this->seed(CaseCategorySeeder::class);

        $this->assertDatabaseCount('case_categories', 19);
        $this->assertDatabaseHas('case_categories', [
            'id' => $originalNoise->id,
            'name' => 'Noise Complaint',
            'description' => config('barangay.default_categories.Noise Complaint'),
            'is_active' => 1,
            'sort_order' => 39,
        ]);
        $this->assertDatabaseHas('case_categories', ['id' => $local->id, 'description' => 'Local description.', 'sort_order' => 30]);
    }
}
