<?php

namespace Database\Seeders;

use App\Models\SystemSetting;
use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        SystemSetting::setDefaults();

        $this->call(CaseCategorySeeder::class);

        User::updateOrCreate(
            ['email' => 'admin@barangay.gov'],
            [
                'name' => 'Barangay Administrator',
                'role' => 'Administrator',
                'status' => 'Active',
                'password' => Hash::make('password123'),
            ]
        );

        User::updateOrCreate(
            ['email' => 'secretary@barangay.gov'],
            [
                'name' => 'Barangay Secretary',
                'role' => 'Barangay Secretary',
                'status' => 'Active',
                'password' => Hash::make('password123'),
            ]
        );
    }
}
