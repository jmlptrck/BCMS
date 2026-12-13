<?php

namespace Tests\Feature;

use App\Models\SystemSetting;
use App\Models\User;
use App\Services\CaseDocumentWording;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class DocumentTemplateControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_barangay_secretary_can_edit_templates_without_access_to_system_settings(): void
    {
        $secretary = User::factory()->create(['role' => 'Barangay Secretary', 'status' => 'Active']);
        $input = $this->templateInput('reklamo', 'en');
        $input['wording']['heading'] = 'Secretary-edited heading.';

        $this->actingAs($secretary)
            ->get(route('settings.document-templates.index'))
            ->assertOk()
            ->assertSee('Document templates')
            ->assertSee(route('settings.document-templates.index'), false);

        $this->post(route('settings.document-templates.update'), $input)
            ->assertRedirect(route('settings.document-templates.index', ['type' => 'reklamo', 'language' => 'en']))
            ->assertSessionHas('success');
        $this->assertDatabaseHas('system_settings', ['key' => 'document_wording_template_reklamo_en']);

        $this->get(route('settings.index'))->assertForbidden();
    }

    public function test_users_without_template_permission_cannot_read_preview_or_save_wording(): void
    {
        $user = User::factory()->create(['role' => 'Lupon Member', 'status' => 'Active']);

        $this->actingAs($user)
            ->get(route('settings.document-templates.index'))
            ->assertForbidden();

        $this->post(route('settings.document-templates.preview'), [])
            ->assertForbidden();
        $this->post(route('settings.document-templates.update'), [])
            ->assertForbidden();
        $this->assertDatabaseCount('system_settings', 0);

        $this->get(route('dashboard'))
            ->assertOk()
            ->assertDontSee(route('settings.document-templates.index'), false);
    }

    public function test_inactive_barangay_secretary_cannot_open_template_editor(): void
    {
        $secretary = User::factory()->create(['role' => 'Barangay Secretary', 'status' => 'Inactive']);

        $this->actingAs($secretary)
            ->get(route('settings.document-templates.index'))
            ->assertForbidden();
    }

    public function test_guest_is_redirected_to_login_from_template_editor(): void
    {
        $this->get(route('settings.document-templates.index'))
            ->assertRedirect(route('login'));
    }

    public function test_administrator_can_save_template_wording(): void
    {
        $administrator = User::factory()->create(['role' => 'Administrator', 'status' => 'Active']);
        $input = $this->templateInput('reklamo', 'en');
        $input['wording']['opening'] = 'Approved sample wording for this test.';

        $response = $this->actingAs($administrator)
            ->post(route('settings.document-templates.update'), $input);

        $response->assertRedirect(route('settings.document-templates.index', ['type' => 'reklamo', 'language' => 'en']))
            ->assertSessionHas('success', 'Document template wording saved. Existing prepared documents were not changed.');
        $savedWording = json_decode(
            SystemSetting::query()->where('key', 'document_wording_template_reklamo_en')->value('value'),
            true,
            flags: JSON_THROW_ON_ERROR,
        );
        $this->assertSame('Approved sample wording for this test.', $savedWording['opening']);
    }

    public function test_preview_uses_sample_data_escapes_wording_and_does_not_save(): void
    {
        $administrator = User::factory()->create(['role' => 'Administrator', 'status' => 'Active']);
        $input = $this->templateInput('reklamo', 'en');
        $input['wording']['opening'] = 'Preview <script>alert(1)</script> wording.';

        $response = $this->actingAs($administrator)
            ->post(route('settings.document-templates.preview'), $input);

        $response->assertOk()
            ->assertSee('Sample Complainant')
            ->assertSee('Preview &lt;script&gt;alert(1)&lt;/script&gt; wording.', false)
            ->assertDontSee('<script>alert(1)</script>', false);
        $this->assertDatabaseMissing('system_settings', ['key' => 'document_wording_template_reklamo_en']);
    }

    public function test_return_preview_requires_the_service_recipient_placeholder(): void
    {
        $administrator = User::factory()->create(['role' => 'Administrator', 'status' => 'Active']);
        $input = $this->templateInput('return', 'en');
        $input['wording']['method_dwelling'] = 'Delivery wording with no recipient token.';

        $this->actingAs($administrator)
            ->from(route('settings.document-templates.index', ['type' => 'return', 'language' => 'en']))
            ->post(route('settings.document-templates.preview'), $input)
            ->assertRedirect(route('settings.document-templates.index', ['type' => 'return', 'language' => 'en']))
            ->assertSessionHasErrors([
                'wording.method_dwelling' => 'Keep the :recipient placeholder so the service recipient remains in the document.',
            ]);
    }

    #[TestWith(['reklamo', 'en'])]
    #[TestWith(['reklamo', 'ceb'])]
    #[TestWith(['notice', 'en'])]
    #[TestWith(['notice', 'ceb'])]
    #[TestWith(['conciliation_notice', 'en'])]
    #[TestWith(['conciliation_notice', 'ceb'])]
    #[TestWith(['summons', 'en'])]
    #[TestWith(['summons', 'ceb'])]
    #[TestWith(['return', 'en'])]
    #[TestWith(['return', 'ceb'])]
    #[TestWith(['settlement', 'en'])]
    #[TestWith(['settlement', 'ceb'])]
    public function test_preview_renders_each_template_with_sample_data(string $type, string $language): void
    {
        $administrator = User::factory()->create(['role' => 'Administrator', 'status' => 'Active']);

        $response = $this->actingAs($administrator)
            ->post(route('settings.document-templates.preview'), $this->templateInput($type, $language));

        $response->assertOk();
        if ($type === 'return') {
            $response->assertSee('Sample Service Officer');
        } else {
            $response->assertSee('Sample Complainant');
        }
    }

    #[TestWith(['reklamo', 'Executed on the 15 day of January, 2026.'])]
    #[TestWith(['notice', '9:00 o’clock in the morning on February 20, 2026'])]
    #[TestWith(['conciliation_notice', 'before the Pangkat on February 20, 2026 at 9:00 o’clock in the morning'])]
    #[TestWith(['summons', 'on the 20 day of February, 2026 at 9:00'])]
    #[TestWith(['return', 'respondent Sample Respondent on the 10 day of February, 2026.'])]
    #[TestWith(['settlement', 'Executed this 20 day of February, 2026.'])]
    public function test_preview_preserves_spacing_around_date_phrases(string $type, string $expectedText): void
    {
        $administrator = User::factory()->create(['role' => 'Administrator', 'status' => 'Active']);

        $this->actingAs($administrator)
            ->post(route('settings.document-templates.preview'), $this->templateInput($type, 'en'))
            ->assertOk()
            ->assertSeeText($expectedText);
    }

    private function templateInput(string $type, string $language): array
    {
        $fields = app(CaseDocumentWording::class)->fields($type, $language);

        return [
            'type' => $type,
            'language' => $language,
            'common' => array_map(fn (array $field): string => $field['value'], $fields['common']),
            'wording' => array_map(fn (array $field): string => $field['value'], $fields['wording']),
        ];
    }
}
