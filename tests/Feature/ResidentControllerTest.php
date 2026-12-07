<?php

namespace Tests\Feature;

use App\Models\Resident;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ResidentControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_inactive_resident_module_is_inaccessible_and_data_is_preserved(): void
    {
        $user = User::factory()->create(['role' => 'Administrator', 'status' => 'Active']);
        $resident = Resident::create(['full_name' => 'Preserved resident', 'address' => 'Barangay']);
        $this->actingAs($user);
        foreach (['/residents', '/residents/create', '/residents/'.$resident->id, '/residents/'.$resident->id.'/edit'] as $url) {
            $this->get($url)->assertNotFound();
        }
        $this->post('/residents', [])->assertNotFound();
        $this->put('/residents/'.$resident->id, [])->assertNotFound();
        $this->delete('/residents/'.$resident->id)->assertNotFound();
        $this->assertDatabaseHas('residents', ['id' => $resident->id, 'full_name' => 'Preserved resident']);
        $this->get('/dashboard')->assertOk()->assertDontSee('>Residents<', false);
    }
}
