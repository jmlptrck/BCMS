<?php

namespace Database\Seeders;

use App\Models\CaseCategory;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class CaseCategorySeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function (): void {
            $sortOrder = (int) CaseCategory::query()->max('sort_order');

            foreach (config('barangay.default_categories', []) as $name => $description) {
                $category = CaseCategory::query()->firstOrCreate(
                    ['name' => $name],
                    ['description' => $description, 'is_active' => true, 'sort_order' => $sortOrder + 1],
                );

                if ($category->wasRecentlyCreated) {
                    $sortOrder++;
                } elseif (blank($category->description) || $category->description === 'Default case category for barangay operations.') {
                    $category->update(['description' => $description]);
                }
            }
        }, attempts: 3);
    }
}
