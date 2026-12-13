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
            'cfa_template_unsuccessful_conciliation' => 'KP Form 20-A wording.',
            'cfa_template_repudiated_settlement' => 'KP Form 20 wording.',
            'cfa_template_respondent_nonappearance' => 'KP Form 20-B wording.',
            'cfa_forms_approved' => '1',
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
            'key' => 'cfa_template_unsuccessful_conciliation',
            'value' => 'KP Form 20-A wording.',
        ]);
        $this->assertDatabaseHas('system_settings', [
            'key' => 'cfa_template_respondent_nonappearance',
            'value' => 'KP Form 20-B wording.',
        ]);
        $this->assertDatabaseHas('system_settings', [
            'key' => 'cfa_forms_approved',
            'value' => '1',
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

    public function test_settings_form_shows_each_provided_kp_certificate_template(): void
    {
        $user = User::factory()->create(['role' => 'Administrator', 'status' => 'Active']);

        $response = $this->actingAs($user)->get(route('settings.index'));

        $response->assertOk()
            ->assertSee('KP Form 20-A')
            ->assertSee('KP Form 20')
            ->assertSee('KP Form 20-B')
            ->assertSee('There was a personal confrontation between the parties before the Punong Barangay but mediation failed.');
    }

    public function test_certificate_authorized_secretary_can_review_cfa_templates_without_a_captain_account(): void
    {
        $secretary = User::factory()->create([
            'role' => 'Barangay Secretary',
            'status' => 'Active',
            'can_manage_certificates' => true,
        ]);

        $this->actingAs($secretary)->get(route('settings.index'))
            ->assertOk()
            ->assertSee('Certificate to File Action templates')
            ->assertSee('KP Form No. 20-A')
            ->assertSee('KP Form No. 20-B')
            ->assertSee('No captain account is required.');

        $this->actingAs($secretary)->post(route('settings.store'), [
            'document_barangay_name' => 'Colorado',
            'document_official_name' => 'Secretary Name',
            'document_official_title' => 'Barangay Secretary',
            'document_city' => 'Digos',
            'document_province' => 'Davao del Sur',
            'document_paper_size' => 'A4',
            'cfa_template_unsuccessful_conciliation' => 'Updated KP Form 20-A template.',
            'cfa_template_repudiated_settlement' => 'Updated KP Form 20 template.',
            'cfa_template_respondent_nonappearance' => 'Updated KP Form 20-B template.',
            'cfa_forms_approved' => '1',
            'cfa_authorized_signatories' => 'Secretary and Lupon Chairman',
            'cfa_paper_size' => 'Legal',
        ])->assertRedirect(route('settings.index'))
            ->assertSessionHas('success', 'Document and CFA template settings saved.');

        $this->assertDatabaseHas('system_settings', [
            'key' => 'cfa_template_unsuccessful_conciliation',
            'value' => 'Updated KP Form 20-A template.',
        ]);
        $this->assertDatabaseHas('system_settings', [
            'key' => 'cfa_forms_approved',
            'value' => '1',
        ]);
    }

    public function test_secretary_without_certificate_authorization_cannot_manage_cfa_templates(): void
    {
        $secretary = User::factory()->create(['role' => 'Barangay Secretary', 'status' => 'Active']);

        $this->actingAs($secretary)->get(route('settings.index'))->assertForbidden();
    }
}
