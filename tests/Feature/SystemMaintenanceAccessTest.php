<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SystemMaintenanceAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_secretary_cannot_open_database_maintenance(): void
    {
        $secretary = User::factory()->create([
            'role' => 'Barangay Secretary',
            'status' => 'Active',
        ]);

        $this->actingAs($secretary)
            ->get(route('maintenance.index'))
            ->assertForbidden();
    }

    public function test_secretary_cannot_run_database_integrity_checks(): void
    {
        $secretary = User::factory()->create([
            'role' => 'Barangay Secretary',
            'status' => 'Active',
        ]);

        $this->actingAs($secretary)
            ->post(route('maintenance.integrity-check'))
            ->assertForbidden();
    }
}
