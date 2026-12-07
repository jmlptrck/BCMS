<?php

namespace Tests\Feature;

use App\Models\SystemSetting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SettingControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_settings_are_saved_with_success_feedback(): void
    {
        $user = User::factory()->create(['role' => 'Administrator', 'status' => 'Active']);

        $response = $this->actingAs($user)->post(route('settings.store'), [
            'barangay_name' => 'Sample Barangay',
            'barangay_address' => 'Sample address',
            'barangay_contact' => '555-0100',
            'barangay_email' => 'office@example.test',
            'cfa_template' => 'Barangay-approved draft template.',
            'cfa_paper_size' => 'A4',
        ]);

        $response->assertRedirect(route('settings.index'))
            ->assertSessionHas('success', 'System settings updated successfully.');
        $this->assertDatabaseHas('system_settings', [
            'key' => 'barangay_name',
            'value' => 'Sample Barangay',
        ]);
        $this->assertDatabaseHas('system_settings', [
            'key' => 'barangay_email',
            'value' => 'office@example.test',
        ]);
        $this->assertDatabaseHas('system_settings', [
            'key' => 'cfa_template',
            'value' => 'Barangay-approved draft template.',
        ]);
    }

    public function test_invalid_settings_email_is_rejected_without_overwriting_saved_values(): void
    {
        $user = User::factory()->create(['role' => 'Administrator', 'status' => 'Active']);
        SystemSetting::create(['key' => 'barangay_name', 'group' => 'system', 'value' => 'Existing Barangay']);

        $response = $this->actingAs($user)->from(route('settings.index'))->post(route('settings.store'), [
            'barangay_name' => 'Attempted Change',
            'barangay_email' => 'not-an-email',
        ]);

        $response->assertRedirect(route('settings.index'))
            ->assertSessionHasErrors('barangay_email');
        $this->assertDatabaseHas('system_settings', [
            'key' => 'barangay_name',
            'value' => 'Existing Barangay',
        ]);
    }

    public function test_settings_form_shows_template_placeholders_without_inventing_certificate_text(): void
    {
        $user = User::factory()->create(['role' => 'Administrator', 'status' => 'Active']);

        $response = $this->actingAs($user)->get(route('settings.index'));

        $response->assertOk()
            ->assertSee('{{case_number}}')
            ->assertSee('No official wording is provided by this system.');
    }
}
