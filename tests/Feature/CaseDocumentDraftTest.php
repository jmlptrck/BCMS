<?php

namespace Tests\Feature;

use App\Models\CaseCategory;
use App\Models\CaseModel;
use App\Models\User;
use App\Services\CaseDocumentDrafts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class CaseDocumentDraftTest extends TestCase
{
    use RefreshDatabase;

    private function registeredCase(): CaseModel
    {
        $this->actingAs(User::factory()->create(['role' => 'Barangay Secretary', 'status' => 'Active']));
        $category = CaseCategory::create(['name' => 'Draft category', 'is_active' => true]);
        $this->post(route('cases.store'), ['complainant_name' => 'Draft Complainant', 'respondent_name' => 'Draft Respondent', 'complainant_address' => 'Purok One', 'category_id' => $category->id, 'complaint_date' => '2026-01-01', 'complaint_description' => 'Recorded description'])->assertSessionHasNoErrors()->assertRedirect();

        return CaseModel::sole();
    }

    #[TestWith(['en'])]
    #[TestWith(['ceb'])]
    public function test_every_registered_type_can_be_previewed_without_creating_documents_or_certifications(string $language): void
    {
        $case = $this->registeredCase();
        $this->get(route('cases.show', $case))->assertOk()->assertSee('data-document-grid', false)->assertSee('Preview draft');
        foreach (app(CaseDocumentDrafts::class)->types() as $type => $label) {
            $this->get(route('cases.documents.draft', [$case, 'type' => $type, 'document_language' => $language]))
                ->assertOk()->assertSee('AUTO-FILLED DRAFT')->assertSee(in_array($type, ['return', 'summons'], true) ? 'Draft Respondent' : 'Draft Complainant');
        }
        $this->assertDatabaseCount('case_documents', 0);
        $this->assertDatabaseCount('case_certificates', 0);
        $this->assertDatabaseCount('summons_services', 0);
        $this->assertSame(9, count(app(CaseDocumentDrafts::class)->types()));
    }

    public function test_drafts_refresh_from_case_hearing_and_service_changes_without_overwriting_saved_documents(): void
    {
        $case = $this->registeredCase();
        $case->documents()->create(['type' => 'reklamo', 'revision' => 1, 'status' => 'Issued', 'snapshot' => ['subject' => 'Original'], 'html' => '<p>Original issued content</p>']);
        $case->update(['complaint_description' => 'New description <script>alert(1)</script>']);
        $this->get(route('cases.documents.draft', [$case, 'type' => 'reklamo']))->assertOk()->assertSee('New description')->assertDontSee('<script>alert(1)</script>', false);
        $hearing = $case->mediationSessions()->create(['title' => 'Draft hearing', 'scheduled_at' => '2026-02-03 09:30:00', 'hearing_type' => 'Mediation', 'status' => 'Scheduled']);
        $party = $case->parties()->where('role', 'respondent')->sole();
        $context = ['hearing_id' => $hearing->id, 'party_id' => $party->id];
        $snapshot = app(CaseDocumentDrafts::class)->snapshot($case, 'return', $context);
        $this->assertSame('2026-02-03 09:30:00', $snapshot['hearing_at']);
        $this->assertNull($snapshot['service']);
        $summons = $case->documents()->create(['type' => 'summons', 'revision' => 1, 'status' => 'Issued', 'hearing_id' => $hearing->id, 'party_id' => $party->id, 'snapshot' => [], 'html' => '<p>Saved summons</p>']);
        DB::table('summons_services')->insert(['case_id' => $case->id, 'case_document_id' => $summons->id, 'hearing_id' => $hearing->id, 'party_id' => $party->id, 'status' => 'Completed', 'method' => 'personal', 'attempted_at' => '2026-02-01 10:00:00', 'officer' => 'Recorded Officer']);
        $this->get(route('cases.documents.draft', [$case, 'type' => 'return', ...$context]))->assertOk()->assertSee('Recorded Officer');
        $this->get(route('cases.documents.draft', [$case, 'type' => 'return', ...$context]))->assertOk();
        $this->assertDatabaseCount('case_documents', 2);
        $this->assertDatabaseCount('summons_services', 1);
        $this->assertSame('<p>Original issued content</p>', $case->documents()->where('type', 'reklamo')->sole()->html);
    }

    public function test_each_hearing_and_recipient_has_a_distinct_read_only_preview_context(): void
    {
        $case = $this->registeredCase();
        $secondParty = $case->parties()->create(['role' => 'respondent', 'full_name' => 'Second Recipient', 'active' => true]);
        $first = $case->mediationSessions()->create(['title' => 'First', 'scheduled_at' => '2026-02-03 09:00:00', 'hearing_type' => 'Mediation', 'status' => 'Scheduled']);
        $second = $case->mediationSessions()->create(['title' => 'Second', 'scheduled_at' => '2026-02-10 14:00:00', 'hearing_type' => 'Conciliation', 'status' => 'Scheduled']);
        $instances = app(CaseDocumentDrafts::class)->instances($case, 'return');
        $this->assertCount(4, $instances);
        $this->get(route('cases.documents.draft', [$case, 'type' => 'summons', 'hearing_id' => $second->id, 'party_id' => $secondParty->id]))->assertOk()->assertSee('Second Recipient')->assertSee('February');
        $this->assertSame('2026-02-10 14:00:00', app(CaseDocumentDrafts::class)->snapshot($case, 'summons', ['hearing_id' => $second->id, 'party_id' => $secondParty->id])['hearing_at']);
        $second->update(['scheduled_at' => '2026-02-12 15:00:00']);
        $this->get(route('cases.documents.draft', [$case, 'type' => 'summons', 'hearing_id' => $second->id, 'party_id' => $secondParty->id]))->assertOk()->assertSee('Second Recipient');
        $this->assertSame('2026-02-12 15:00:00', app(CaseDocumentDrafts::class)->snapshot($case, 'summons', ['hearing_id' => $second->id, 'party_id' => $secondParty->id])['hearing_at']);
        $this->assertDatabaseCount('case_documents', 0);
        $this->assertDatabaseCount('summons_services', 0);
    }

    public function test_preview_context_is_scoped_and_unsupported_languages_are_rejected(): void
    {
        $first = $this->registeredCase();
        $other = CaseModel::create(['case_number' => 'FOREIGN-1', 'title' => 'Other case', 'category_id' => $first->category_id, 'complaint_date' => '2026-01-01', 'complaint_description' => 'Private']);
        $hearing = $other->mediationSessions()->create(['title' => 'Other hearing', 'scheduled_at' => now(), 'status' => 'Scheduled']);
        $this->get(route('cases.documents.draft', [$first, 'type' => 'notice', 'hearing_id' => $hearing->id]))->assertNotFound();
        $this->get(route('cases.documents.draft', [$first, 'type' => 'not-supported']))->assertSessionHasErrors('type');
        foreach (['fil', 'tl'] as $language) {
            $this->get(route('cases.documents.draft', [$first, 'type' => 'reklamo', 'document_language' => $language]))->assertSessionHasErrors('document_language');
        }
        $this->app['auth']->forgetGuards();
        $this->get(route('cases.documents.draft', [$first, 'type' => 'reklamo']))->assertRedirect(route('login'));
    }
}
