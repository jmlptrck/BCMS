<?php

namespace Tests\Feature;

use App\Models\CaseCategory;
use App\Models\CaseDocument;
use App\Models\CaseModel;
use App\Models\SystemSetting;
use App\Models\User;
use App\Services\CaseDocumentWording;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class ComplaintDocumentsTest extends TestCase
{
    use RefreshDatabase;

    public function test_multiple_parties_relief_and_long_complaint_are_saved_and_searchable_without_residents(): void
    {
        $case = $this->registerComplaint(true);
        $this->assertDatabaseCount('residents', 0);
        $this->assertDatabaseCount('case_parties', 4);
        $this->assertSame('Fictional Complainant, Fictional Second Complainant', $case->complainant_name);
        $this->assertSame('Repair the fictional fence.', $case->requested_relief);
        $this->assertDatabaseHas('case_parties', ['full_name' => 'Fictional Second Respondent', 'address' => 'Purok Test 2', 'capacity' => 'Representative']);
        $this->get(route('cases.index', ['search' => 'Fictional Second Respondent']))->assertOk()->assertSee($case->case_number);
        $this->get(route('cases.edit', $case))->assertOk()->assertSee('Fictional Second Complainant')->assertSee('Add Respondent');
        $document = $this->prepare($case, 'reklamo');
        $this->assertStringContainsString(trim(str_repeat('Fictional details. ', 500)), $document->html);
        $this->assertStringContainsString('Repair the fictional fence.', $document->html);
        $this->assertStringContainsString('Fictional Second Complainant', $document->html);
        $this->assertStringContainsString('Fictional Official', $document->html);
        $this->assertSame('Received', $case->fresh()->status);
        $this->get(route('cases.show', $case))->assertOk()->assertSee('tab-documents', false);
    }

    public function test_summons_prepares_a_printable_blank_return_and_edits_preserve_both_originals(): void
    {
        $case = $this->registerComplaint();
        $hearing = $this->hearing($case);
        $party = $case->parties()->where('role', 'respondent')->sole();
        $selection = ['party_id' => $party->id, 'hearing_id' => $hearing->id];
        $summons = $this->prepare($case, 'summons', $selection);
        $return = $case->documents()->where('type', 'return')->sole();
        self::assertSame($summons->id, $return->snapshot['source_summons_id']);
        self::assertSame($selection, $return->only(['party_id', 'hearing_id']));
        self::assertNull($return->snapshot['service']);
        self::assertStringContainsString($party->full_name, $return->html);
        $this->get(route('cases.documents.show', [$case, $summons, 'paired' => 1]))->assertOk()
            ->assertViewHas('previewHtml', fn (string $html): bool => substr_count($html, '<section class="bundle-page') === 2);
        $this->get(route('cases.documents.show', [$case, $return]))->assertOk()->assertViewHas('previewHtml', $return->html);
        $this->activity($case, $summons, 'Issued');
        $resolution = $case->resolution()->create(['successful_settlement' => true, 'final_resolution' => 'Original terms',
            'settlement_date' => '2026-11-28', 'recorded_by' => auth()->id()]);
        $originalHearing = $hearing->fresh()->getAttributes();
        $originalResolution = $resolution->fresh()->getAttributes();
        $caseData = $case->only(['category_id', 'complainant_name', 'complaint_description']);
        $this->put(route('cases.update', $case), $caseData + ['respondent_name' => 'Corrected respondent',
            'complaint_date' => '2026-11-22', 'requested_relief' => 'Corrected relief'])->assertSessionHasNoErrors()->assertSessionHas('success');
        self::assertSame($originalHearing, $hearing->fresh()->getAttributes());
        self::assertSame($originalResolution, $resolution->fresh()->getAttributes());
        self::assertSame($summons->html, $summons->fresh()->html);
        self::assertSame($return->html, $return->fresh()->html);
        $new = $this->prepare($case, 'summons', $selection);
        self::assertSame('Corrected respondent', $new->snapshot['recipient']);
        self::assertSame('Corrected relief', $new->snapshot['relief']);
        self::assertSame('2026-11-22', $new->snapshot['complaint_date']);
        self::assertSame('2026-11-22 00:00:00', $new->snapshot['received_at']);
        $this->assertDatabaseHas('case_updates', ['case_id' => $case->id, 'type' => 'case', 'user_id' => auth()->id()]);
        $this->getJson(route('activities.index', ['type' => 'case']))->assertOk()->assertSee('Case information updated');
        $viewer = User::factory()->create(['role' => 'Lupon Member', 'status' => 'Active']);
        $this->actingAs($viewer)->get(route('cases.edit', $case))->assertForbidden();
        $this->put(route('cases.update', $case), $caseData)->assertForbidden();
    }

    public function test_required_primary_parties_and_invalid_additional_parties_are_rejected(): void
    {
        $case = $this->registerComplaint();
        $data = $case->only(['title', 'category_id', 'incident_location', 'complaint_description']);
        $data += ['incident_date' => '2026-11-20', 'complaint_date' => '2026-11-21', 'complainant_name' => ' ', 'respondent_name' => '', 'respondents' => [['full_name' => ' ']]];
        $this->post(route('cases.store'), $data)->assertSessionHasErrors(['complainant_name', 'respondent_name', 'respondents.0.full_name']);
        $this->assertDatabaseCount('cases', 1);
    }

    public function test_notice_and_summons_use_hearing_snapshots_without_recording_receipt_or_service(): void
    {
        $case = $this->registerComplaint(true);
        $hearing = $this->hearing($case);
        $notice = $this->prepare($case, 'notice', ['hearing_id' => $hearing->id]);
        $respondent = $case->parties()->where('role', 'respondent')->orderByDesc('id')->first();
        $summons = $this->prepare($case, 'summons', ['hearing_id' => $hearing->id, 'party_id' => $respondent->id]);
        $this->assertStringContainsString('KP #8', $notice->html);
        $this->assertStringContainsString('afternoon', $notice->html);
        $this->assertSame('Fictional Second Respondent', $summons->snapshot['recipient']);
        $this->assertDatabaseCount('document_events', 0);
        $this->assertDatabaseCount('summons_services', 0);
        $oldHtml = $summons->html;
        $hearing->update(['scheduled_at' => '2026-12-10 09:00:00']);
        $case->update(['complaint_description' => 'Changed later']);
        $new = $this->prepare($case, 'summons', ['hearing_id' => $hearing->id, 'party_id' => $respondent->id]);
        $this->assertSame(2, $new->revision);
        $this->assertSame($oldHtml, $summons->fresh()->html);
        $this->assertSame('2026-12-01 14:30:00', $summons->snapshot['hearing_at']);
        $this->assertSame('Scheduled', $hearing->fresh()->status);
        $this->post(route('cases.documents.events', [$case, $notice]), ['kind' => 'Received', 'actual_at' => '2026-11-27 10:00:00', 'details' => 'Fictional recipient', 'confirmed' => 1])->assertSessionHasErrors('document');
        $this->activity($case, $notice, 'Issued');
        $this->activity($case, $notice, 'Received');
        $this->assertSame('Received', $notice->fresh()->status);
        $this->assertDatabaseHas('document_events', ['case_document_id' => $notice->id, 'kind' => 'Received']);
        $receivedNotice = $case->documents()->where('type', 'notice')->latest('revision')->first();
        $this->assertSame(2, $receivedNotice->revision);
        $this->assertStringContainsString('Fictional activity confirmation', $receivedNotice->html);
        $this->assertStringNotContainsString('Fictional activity confirmation', $notice->fresh()->html);
    }

    #[TestWith(['notice'])]
    #[TestWith(['conciliation_notice'])]
    #[TestWith(['summons'])]
    #[TestWith(['return'])]
    #[TestWith(['settlement'])]
    public function test_requested_document_preparation_opens_with_that_document_first(string $type): void
    {
        $case = $this->registerComplaint();

        $response = $this->get(route('cases.show', [$case, 'document' => $type]));

        $response->assertOk();

        $content = $response->getContent();
        $selectedDocumentPosition = strpos($content, 'id="prepare-'.$type.'"');
        $defaultDocumentPosition = strpos($content, 'id="prepare-reklamo"');

        $this->assertNotFalse($selectedDocumentPosition);
        $this->assertNotFalse($defaultDocumentPosition);
        $this->assertLessThan($defaultDocumentPosition, $selectedDocumentPosition);
    }

    public function test_conciliation_notice_uses_pangkat_hearing_and_records_both_party_notification(): void
    {
        $case = $this->registerComplaint(true);
        $hearing = $this->hearing($case, 'Conciliation');
        $chairperson = 'Fictional Pangkat Chairperson';

        $notice = $this->prepare($case, 'conciliation_notice', [
            'hearing_id' => $hearing->id,
            'pangkat_chairperson_name' => $chairperson,
        ]);

        $this->assertSame('conciliation_notice', $notice->type);
        $this->assertSame($hearing->id, $notice->hearing_id);
        $this->assertSame($chairperson, $notice->snapshot['pangkat_chairperson_name']);
        $this->assertStringContainsString('NOTICE OF HEARING', $notice->html);
        $this->assertStringContainsString('(CONCILIATION PROCEEDINGS)', $notice->html);
        $this->assertStringContainsString('Fictional Second Complainant', $notice->html);
        $this->assertStringContainsString('Fictional Second Respondent', $notice->html);
        $this->assertStringContainsString('Fictional Pangkat Chairperson', $notice->html);
        $this->assertStringContainsString('KP #12', $notice->html);

        $this->activity($case, $notice, 'Issued');
        $this->activity($case, $notice, 'Received');

        $receivedNotice = $case->documents()->where('type', 'conciliation_notice')->latest('revision')->firstOrFail();
        $this->assertSame('Received', $receivedNotice->status);
        $this->assertSame('Fictional activity confirmation', $receivedNotice->snapshot['receipt']['details']);
        $this->assertDatabaseHas('case_updates', [
            'case_id' => $case->id,
            'type' => 'document',
            'message' => 'Notice of Hearing (Conciliation Proceedings) revision 1: Issued explicitly recorded.',
        ]);
        $this->assertSame('Received', $case->fresh()->status);
    }

    public function test_conciliation_notice_rejects_mediation_schedule_and_missing_pangkat_chairperson(): void
    {
        $case = $this->registerComplaint();
        $mediation = $this->hearing($case);
        $conciliation = $this->hearing($case, 'Conciliation');
        $payload = [
            'type' => 'conciliation_notice',
            'prepared_date' => '2026-11-28',
            'hearing_id' => $mediation->id,
            'pangkat_chairperson_name' => 'Fictional Pangkat Chairperson',
            ...$this->languageSelection(),
        ];

        $this->post(route('cases.documents.store', $case), $payload)->assertSessionHasErrors('hearing_id');
        $this->post(route('cases.documents.store', $case), [
            ...$payload,
            'hearing_id' => $conciliation->id,
            'pangkat_chairperson_name' => '',
        ])->assertSessionHasErrors('pangkat_chairperson_name');

        $this->assertDatabaseCount('case_documents', 0);
    }

    public function test_users_without_hearing_permission_cannot_prepare_conciliation_notices(): void
    {
        $case = $this->registerComplaint();
        $hearing = $this->hearing($case, 'Conciliation');
        Config::set('barangay.roles.Document Clerk', ['manage_cases']);
        $user = User::factory()->create(['role' => 'Document Clerk', 'status' => 'Active']);

        $this->actingAs($user)->post(route('cases.documents.store', $case), [
            'type' => 'conciliation_notice',
            'prepared_date' => '2026-11-28',
            'hearing_id' => $hearing->id,
            'pangkat_chairperson_name' => 'Fictional Pangkat Chairperson',
            ...$this->languageSelection(),
        ])->assertForbidden();

        $this->assertDatabaseCount('case_documents', 0);
    }

    public function test_service_attempts_and_officers_return_use_only_recorded_facts(): void
    {
        $case = $this->registerComplaint();
        $hearing = $this->hearing($case);
        $party = $case->parties()->where('role', 'respondent')->first();
        $summons = $this->prepare($case, 'summons', ['hearing_id' => $hearing->id, 'party_id' => $party->id]);
        $url = route('cases.documents.services', [$case, $summons]);
        $this->post($url, ['status' => 'Pending'])->assertSessionHasErrors('service');
        $this->activity($case, $summons, 'Issued');
        $this->post($url, ['status' => 'Pending'])->assertSessionHasNoErrors();
        $this->post($url, ['status' => 'Unsuccessful', 'attempted_at' => '2026-11-26 09:00:00', 'officer' => 'Fictional Officer'])->assertSessionHasNoErrors();
        $this->post($url, ['status' => 'Completed', 'method' => 'dwelling', 'attempted_at' => '2026-11-27 09:00:00', 'officer' => 'Fictional Officer'])->assertSessionHasErrors('recipient');
        $this->post($url, ['status' => 'Completed', 'method' => 'dwelling', 'recipient' => 'Fictional Recipient', 'attempted_at' => '2026-11-27 09:00:00', 'officer' => 'Fictional Officer'])->assertSessionHasNoErrors();
        $attempts = DB::table('summons_services')->orderBy('id')->get();
        $this->assertCount(3, $attempts);
        $this->assertNull($attempts[1]->remarks);
        $pendingReturn = $this->prepare($case, 'return', ['service_id' => $attempts[0]->id]);
        $this->assertStringContainsString('No completed service is recorded', $pendingReturn->html);
        $this->assertStringNotContainsString('I served this summons', $pendingReturn->html);
        $return = $this->prepare($case, 'return', ['service_id' => $attempts[2]->id]);
        $this->assertStringContainsString('Fictional Recipient', $return->html);
        $this->assertStringContainsString('Fictional Officer', $return->html);
        $this->assertNull($attempts[2]->acknowledgment);
        $this->assertSame('Received', $case->fresh()->status);
    }

    public function test_legacy_summons_can_be_previewed_with_its_existing_recorded_return(): void
    {
        $case = $this->registerComplaint();
        $hearing = $this->hearing($case);
        $party = $case->parties()->where('role', 'respondent')->sole();
        $fields = ['hearing_id' => $hearing->id, 'party_id' => $party->id, 'revision' => 1, 'status' => 'Issued', 'prepared_by' => auth()->id()];
        $snapshot = ['case_number' => $case->case_number, 'paper' => 'A4', 'recipient' => $party->full_name];
        $summons = $case->documents()->create($fields + ['type' => 'summons', 'snapshot' => $snapshot, 'html' => '<main>Historical summons text</main>']);
        $case->documents()->create($fields + ['type' => 'return',
            'snapshot' => $snapshot + ['source_summons_id' => $summons->id, 'service' => ['id' => 7]],
            'html' => '<main>Historical service text</main>']);

        $this->get(route('cases.documents.show', [$case, $summons, 'paired' => 1]))->assertOk()
            ->assertViewHas('previewHtml', fn (string $html): bool => str_contains($html, 'Historical summons text') && str_contains($html, 'Historical service text'));
        $this->post(route('cases.documents.export', [$case, $summons]), ['action' => 'print', 'include_id' => $summons->id])
            ->assertSessionHasErrors('include_id');
    }

    public function test_settlement_requires_actual_terms_and_generation_does_not_close_or_settle_case(): void
    {
        $case = $this->registerComplaint(true);
        $this->post(route('cases.documents.store', $case), [
            'type' => 'settlement',
            'prepared_date' => '2026-11-28',
            'document_language' => 'en',
            'document_language_confirmed' => '1',
            'settlement_attestor_role' => 'lupon_chairperson',
            'settlement_attestor_name' => 'Fictional Settlement Chair',
        ])->assertSessionHasErrors('document');
        $case->resolution()->create(['settlement_agreement' => "Fictional agreement.\nNo invented terms.", 'final_resolution' => 'Recorded agreement', 'successful_settlement' => true, 'settlement_date' => '2026-11-27']);
        $document = $this->prepare($case, 'settlement', ['document_language' => 'en']);
        $this->assertStringContainsString('AMICABLE SETTLEMENT', $document->html);
        $this->assertStringContainsString('ATTESTATION', $document->html);
        $this->assertStringContainsString("Fictional agreement.\nNo invented terms.", $document->html);
        $this->assertStringContainsString('Fictional Second Respondent', $document->html);
        $this->assertSame('en', $document->snapshot['document_language']);
        $this->assertSame('en', $document->snapshot['settlement_language']);
        $this->assertSame(true, $document->snapshot['settlement_language_confirmed']);
        $this->assertSame('lupon_chairperson', $document->snapshot['settlement_attestor_role']);
        $this->assertSame('Fictional Settlement Chair', $document->snapshot['settlement_attestor_name']);
        $this->assertStringContainsString('Lupon Chairperson', $document->html);
        $this->assertSame('Received', $case->fresh()->status);
        $this->assertNull($case->fresh()->closed_at);
    }

    public function test_settlement_renders_english_and_the_selected_pangkat_chair(): void
    {
        $case = $this->registerComplaint();
        $case->resolution()->create(['settlement_agreement' => 'Fictional English terms.', 'final_resolution' => 'Recorded agreement', 'successful_settlement' => true, 'settlement_date' => '2026-11-27']);

        $document = $this->prepare($case, 'settlement', [
            'document_language' => 'en',
            'settlement_attestor_role' => 'pangkat_chairperson',
            'settlement_attestor_name' => 'Fictional Pangkat Chair <script>alert(1)</script>',
        ]);

        $this->assertSame('en', $document->snapshot['document_language']);
        $this->assertSame('en', $document->snapshot['settlement_language']);
        $this->assertSame('pangkat_chairperson', $document->snapshot['settlement_attestor_role']);
        $this->assertStringContainsString('<html lang="en">', $document->html);
        $this->assertStringContainsString('AMICABLE SETTLEMENT', $document->html);
        $this->assertStringContainsString('ATTESTATION', $document->html);
        $this->assertStringContainsString('Pangkat Chairperson', $document->html);
        $this->assertStringContainsString('Fictional Pangkat Chair &lt;script&gt;alert(1)&lt;/script&gt;', $document->html);
        $this->assertStringNotContainsString('<script>alert(1)</script>', $document->html);
    }

    public function test_settlement_requires_language_confirmation_and_attesting_chair_details(): void
    {
        $case = $this->registerComplaint();
        $case->resolution()->create(['settlement_agreement' => 'Fictional terms.', 'final_resolution' => 'Recorded agreement', 'successful_settlement' => true, 'settlement_date' => '2026-11-27']);

        $this->get(route('cases.show', $case))
            ->assertOk()
            ->assertSee('Document language')
            ->assertDontSee('value="fil"', false)
            ->assertSee('English')
            ->assertSee('Lupon Chairperson')
            ->assertSee('Pangkat Chairperson')
            ->assertSee('Attesting chairperson’s full name')
            ->assertSee('saved case details and free-text entries are not translated.');

        $this->post(route('cases.documents.store', $case), ['type' => 'settlement', 'prepared_date' => '2026-11-28'])
            ->assertSessionHasErrors([
                'document_language' => 'The document language field is required.',
                'document_language_confirmed' => 'The document language confirmed field must be accepted.',
                'settlement_attestor_role' => 'The settlement attestor role field is required.',
                'settlement_attestor_name' => 'The settlement attestor name field is required.',
            ]);

        $this->assertDatabaseCount('case_documents', 0);
    }

    public function test_settlement_rejects_unsupported_language_and_attesting_chair_role(): void
    {
        $case = $this->registerComplaint();
        $case->resolution()->create(['settlement_agreement' => 'Fictional terms.', 'final_resolution' => 'Recorded agreement', 'successful_settlement' => true, 'settlement_date' => '2026-11-27']);

        $this->post(route('cases.documents.store', $case), [
            'type' => 'settlement',
            'prepared_date' => '2026-11-28',
            'document_language' => 'xx',
            'document_language_confirmed' => '1',
            'settlement_attestor_role' => 'unrelated_official',
            'settlement_attestor_name' => 'Fictional Official',
        ])->assertSessionHasErrors([
            'document_language' => 'The selected document language is invalid.',
            'settlement_attestor_role' => 'The selected settlement attestor role is invalid.',
        ]);

        $this->assertDatabaseCount('case_documents', 0);
    }

    #[TestWith(['en'])]
    #[TestWith(['ceb'])]
    public function test_all_case_document_templates_render_in_the_selected_language(string $language): void
    {
        $case = $this->registerComplaint(true);
        $languageDetails = $this->languageSelection($language);
        $hearing = $this->hearing($case);
        $reklamo = $this->prepare($case, 'reklamo', $languageDetails);
        $notice = $this->prepare($case, 'notice', ['hearing_id' => $hearing->id, ...$languageDetails]);
        $respondent = $case->parties()->where('role', 'respondent')->first();
        $summons = $this->prepare($case, 'summons', ['hearing_id' => $hearing->id, 'party_id' => $respondent->id, ...$languageDetails]);
        $this->activity($case, $summons, 'Issued');
        $this->post(route('cases.documents.services', [$case, $summons]), [
            'status' => 'Completed',
            'attempted_at' => '2026-11-27 09:00:00',
            'method' => 'personal',
            'officer' => 'Fictional Officer',
        ])->assertSessionHasNoErrors();
        $service = DB::table('summons_services')->sole();
        $return = $this->prepare($case, 'return', ['service_id' => $service->id, ...$languageDetails]);
        $case->resolution()->create(['settlement_agreement' => 'Fictional settlement terms.', 'final_resolution' => 'Recorded agreement', 'successful_settlement' => true, 'settlement_date' => '2026-11-27']);
        $settlement = $this->prepare($case, 'settlement', $languageDetails);

        $documents = [$reklamo, $notice, $summons, $return, $settlement];
        foreach ($documents as $document) {
            $this->assertSame($language, $document->snapshot['document_language']);
            $this->assertStringContainsString('<html lang="'.$language.'">', $document->html);
        }

        $expectedText = match ($language) {
            'en' => [
                'COMPLAINT',
                'NOTICE OF HEARING',
                'You are hereby summoned',
                'I served this summons',
                'AMICABLE SETTLEMENT',
            ],
            'fil' => [
                'REKLAMO',
                'PAUNAWA SA PAGDINIG',
                'Ikaw/kayo ay inaatasang',
                'Inihatid ko ang patawag',
                'KASUNDUAN SA PAG-AAYOS',
            ],
            default => [
                'REKLAMO',
                'PAHIBALO SA HUSAY',
                'Gipatawag ka/kamo',
                'Akong gitugyan kining patawag',
                'MALINAWONG KASABUTAN',
            ],
        };
        foreach ($documents as $index => $document) {
            $this->assertStringContainsString($expectedText[$index], $document->html);
            $this->assertStringContainsString('Republic of the Philippines<br>', $document->html);
            $this->assertStringContainsString('Province of Davao del Sur<br>', $document->html);
            $this->assertStringContainsString('CITY OF DIGOS<br>', $document->html);
            $this->assertStringContainsString('Barangay of Colorado', $document->html);
            $this->assertStringNotContainsString('OFFICE OF THE LUPONG TAGAPAMAYAPA', $document->html);
        }
        $recipientLabel = match ($language) {
            'fil' => 'PARA KAY:',
            'ceb' => 'ALANG KANG:',
            default => 'TO:',
        };
        $this->assertStringContainsString($recipientLabel, $summons->html);
        $this->assertStringContainsString('Fictional Second Respondent', $summons->html);
        if ($language === 'ceb') {
            $this->assertStringContainsString('<h1>SUMMONS</h1>', $summons->html);
            $this->assertStringNotContainsString('<h1>PATAWAG</h1>', $summons->html);
        }
        $this->assertStringContainsString($language === 'en' ? 'November' : 'Nobyembre', $reklamo->html);
    }

    public function test_document_access_is_authorized_scoped_and_blocked_for_new_activity_after_closure(): void
    {
        $case = $this->registerComplaint();
        $document = $this->prepare($case, 'reklamo');
        $other = $this->registerComplaint();
        $this->get(route('cases.documents.show', [$other, $document]))->assertNotFound();
        $this->post(route('cases.documents.events', [$other, $document]), [])->assertNotFound();
        $case->update(['closed_at' => now(), 'archived_at' => now(), 'status' => 'Closed']);
        $this->get(route('cases.documents.show', [$case, $document]))->assertOk();
        $this->post(route('cases.documents.store', $case), ['type' => 'reklamo', 'prepared_date' => '2026-11-28', ...$this->languageSelection()])->assertSessionHasErrors('document');
        $this->actingAs(User::factory()->create(['role' => 'Lupon Member', 'status' => 'Active']));
        $this->get(route('cases.documents.show', [$case, $document]))->assertForbidden();
        $this->post(route('cases.documents.export', [$case, $document]), ['action' => 'pdf'])->assertForbidden();
    }

    public function test_signed_scan_upload_is_removed_but_existing_scans_remain_downloadable(): void
    {
        Storage::fake('local');
        $case = $this->registerComplaint();
        $document = $this->prepare($case, 'reklamo');
        $path = 'case-documents/fictional-signed.pdf';
        Storage::disk('local')->put($path, 'Fictional PDF');
        $eventId = DB::table('document_events')->insertGetId([
            'case_document_id' => $document->id,
            'kind' => 'Attachment',
            'details' => json_encode(['path' => $path, 'name' => 'fictional-signed.pdf'], JSON_THROW_ON_ERROR),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->post('/cases/'.$case->id.'/documents/'.$document->id.'/attachments', [
            'scan' => 'unavailable upload',
        ])->assertNotFound();
        $this->get(route('cases.documents.scan', [$case, $document, $eventId]))->assertOk();
        $this->assertSame('Prepared', $document->fresh()->status);
        $secretary = User::factory()->create(['role' => 'Barangay Secretary', 'status' => 'Active']);
        $this->actingAs($secretary);
        $this->get(route('cases.documents.show', [$case, $document]))
            ->assertOk()->assertSee('Document preview')->assertDontSee('Attach signed scan');
        $this->get(route('cases.documents.scan', [$case, $document, $eventId]))->assertOk();
    }

    public function test_native_pdf_print_and_bundle_preserve_document_and_case_status(): void
    {
        $case = $this->registerComplaint();
        $reklamo = $this->prepare($case, 'reklamo');
        $hearing = $this->hearing($case);
        $summons = $this->prepare($case, 'summons', ['hearing_id' => $hearing->id, 'party_id' => $case->parties()->where('role', 'respondent')->first()->id]);
        $destination = sys_get_temp_dir().DIRECTORY_SEPARATOR.'documents-'.Str::uuid().'.pdf';
        $pdf = "%PDF-1.4\nFictional offline PDF\n%%EOF";
        $printed = null;
        config(['nativephp.running' => true, 'nativephp-internal.api_url' => 'http://native.test']);
        Http::preventStrayRequests();
        Http::fake([
            'http://native.test/system/print-to-pdf' => Http::response(['result' => base64_encode($pdf)]),
            'http://native.test/dialog/save' => Http::response(['result' => $destination]),
            'http://native.test/system/print-file' => function (ClientRequest $request) use (&$printed) {
                $printed = file_get_contents($request['path']);

                return Http::response(['result' => true]);
            },
        ]);
        try {
            $url = route('cases.documents.export', [$case, $summons]);
            $this->post($url, ['action' => 'pdf', 'include_id' => $reklamo->id])->assertSessionHas('success');
            $this->assertSame($pdf, file_get_contents($destination));
            $this->post($url, ['action' => 'print'])->assertSessionHas('success');
            $this->assertSame($pdf, $printed);
            $return = $case->documents()->where('type', 'return')->sole();
            $this->post(route('cases.documents.export', [$case, $return]), ['action' => 'print', 'include_id' => $summons->id])->assertSessionHas('success');
            Http::assertSent(function (ClientRequest $request): bool {
                if (! str_ends_with($request->url(), '/system/print-to-pdf')) {
                    return false;
                }
                $html = base64_decode($request['html']);

                return str_contains($html, 'SUMMONS') && str_contains($html, 'I served this summons') && strpos($html, 'SUMMONS') < strpos($html, 'I served this summons');
            });
            Http::assertSent(fn (ClientRequest $request) => str_ends_with($request->url(), '/system/print-to-pdf') && str_contains(base64_decode($request['html']), 'COMPLAINT') && str_contains(base64_decode($request['html']), 'SUMMONS'));
            $this->assertSame('Prepared', $summons->fresh()->status);
            $this->assertSame('Received', $case->fresh()->status);
        } finally {
            if (is_file($destination)) {
                unlink($destination);
            }
        }
    }

    public function test_preparation_requires_settings_and_escapes_case_content(): void
    {
        $case = $this->registerComplaint();
        SystemSetting::where('key', 'document_official_name')->delete();
        $this->post(route('cases.documents.store', $case), ['type' => 'reklamo', 'prepared_date' => '2026-11-28', ...$this->languageSelection()])->assertSessionHasErrors('document');
        SystemSetting::create(['key' => 'document_official_name', 'value' => 'Fictional Official']);
        $case->update(['complaint_description' => '<script>alert(1)</script>']);
        $document = $this->prepare($case, 'reklamo');
        $this->assertStringNotContainsString('<script>', $document->html);
        $this->assertStringContainsString('&lt;script&gt;', $document->html);
    }

    public function test_prepared_documents_snapshot_saved_template_wording_per_revision(): void
    {
        $case = $this->registerComplaint();
        $fields = app(CaseDocumentWording::class)->fields('reklamo', 'en');
        $common = array_map(fn (array $field): string => $field['value'], $fields['common']);
        $template = array_map(fn (array $field): string => $field['value'], $fields['wording']);
        $template['opening'] = 'First saved wording for this revision.';
        SystemSetting::updateOrCreate(
            ['key' => 'document_wording_template_reklamo_en'],
            ['group' => 'documents', 'value' => json_encode($template, JSON_THROW_ON_ERROR)],
        );
        SystemSetting::updateOrCreate(
            ['key' => 'document_wording_common_en'],
            ['group' => 'documents', 'value' => json_encode($common, JSON_THROW_ON_ERROR)],
        );

        $firstDocument = $this->prepare($case, 'reklamo');
        $template['opening'] = 'Second saved wording for the next revision.';
        SystemSetting::where('key', 'document_wording_template_reklamo_en')
            ->update(['value' => json_encode($template, JSON_THROW_ON_ERROR)]);
        $secondDocument = $this->prepare($case, 'reklamo');

        $this->assertSame('First saved wording for this revision.', $firstDocument->snapshot['wording']['template']['opening']);
        $this->assertSame('Second saved wording for the next revision.', $secondDocument->snapshot['wording']['template']['opening']);
        $this->assertStringContainsString('First saved wording for this revision.', $firstDocument->fresh()->html);
        $this->assertStringContainsString('Second saved wording for the next revision.', $secondDocument->html);
    }

    public function test_non_admin_case_history_hides_document_revision_list(): void
    {
        $case = $this->registerComplaint();
        $this->prepare($case, 'reklamo');
        $this->prepare($case, 'reklamo');
        $this->actingAs(User::factory()->create(['role' => 'Barangay Secretary', 'status' => 'Active']));

        $this->get(route('cases.show', $case))
            ->assertOk()
            ->assertSee('Preview current document')
            ->assertDontSee('Preview revision')
            ->assertDontSee('Reklamo revision');
    }

    public function test_non_admin_cannot_open_an_older_document_revision(): void
    {
        $case = $this->registerComplaint();
        $olderDocument = $this->prepare($case, 'reklamo');
        $this->prepare($case, 'reklamo');
        $this->actingAs(User::factory()->create(['role' => 'Barangay Secretary', 'status' => 'Active']));

        $this->get(route('cases.documents.show', [$case, $olderDocument]))->assertForbidden();
    }

    public function test_non_admin_can_open_the_current_document_without_revision_number(): void
    {
        $case = $this->registerComplaint();
        $this->prepare($case, 'reklamo');
        $currentDocument = $this->prepare($case, 'reklamo');
        $this->actingAs(User::factory()->create(['role' => 'Barangay Secretary', 'status' => 'Active']));

        $this->get(route('cases.documents.show', [$case, $currentDocument]))
            ->assertOk()
            ->assertSee('Current document')
            ->assertDontSee('Revision 2');
    }

    public function test_each_respondent_can_open_their_current_summons(): void
    {
        $case = $this->registerComplaint(true);
        $hearing = $this->hearing($case);
        $respondents = $case->parties()->where('role', 'respondent')->where('active', true)->orderBy('id')->get();
        $firstSummons = $this->prepare($case, 'summons', ['hearing_id' => $hearing->id, 'party_id' => $respondents[0]->id]);
        $secondSummons = $this->prepare($case, 'summons', ['hearing_id' => $hearing->id, 'party_id' => $respondents[1]->id]);
        $this->assertSame(1, $firstSummons->revision);
        $this->assertSame(2, $secondSummons->revision);
        $this->actingAs(User::factory()->create(['role' => 'Barangay Secretary', 'status' => 'Active']));

        $this->get(route('cases.documents.show', [$case, $firstSummons]))
            ->assertOk()
            ->assertSee('Current document')
            ->assertDontSee('Revision 1');
    }

    public function test_administrator_can_open_an_older_document_revision(): void
    {
        $case = $this->registerComplaint();
        $olderDocument = $this->prepare($case, 'reklamo');
        $this->prepare($case, 'reklamo');

        $this->get(route('cases.documents.show', [$case, $olderDocument]))
            ->assertOk()
            ->assertSee('Revision 1');
    }

    public function test_non_admin_cannot_export_an_older_document_revision(): void
    {
        $case = $this->registerComplaint();
        $olderDocument = $this->prepare($case, 'reklamo');
        $this->prepare($case, 'reklamo');
        $this->actingAs(User::factory()->create(['role' => 'Barangay Secretary', 'status' => 'Active']));

        $this->post(route('cases.documents.export', [$case, $olderDocument]), ['action' => 'pdf'])->assertForbidden();
    }

    public function test_non_admin_cannot_download_an_attachment_from_an_older_document_revision(): void
    {
        Storage::fake('local');
        $case = $this->registerComplaint();
        $olderDocument = $this->prepare($case, 'reklamo');
        $eventId = DB::table('document_events')->insertGetId([
            'case_document_id' => $olderDocument->id,
            'kind' => 'Attachment',
            'details' => json_encode(['path' => 'case-documents/old.pdf', 'name' => 'old.pdf'], JSON_THROW_ON_ERROR),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $this->prepare($case, 'reklamo');
        $this->actingAs(User::factory()->create(['role' => 'Barangay Secretary', 'status' => 'Active']));

        $this->get(route('cases.documents.scan', [$case, $olderDocument, $eventId]))->assertForbidden();
    }

    #[TestWith(['personal', null])]
    #[TestWith(['refused', null])]
    #[TestWith(['office', 'Fictional Office Recipient'])]
    public function test_other_recorded_service_methods_render_the_selected_mode(string $method, ?string $recipient): void
    {
        $case = $this->registerComplaint();
        $hearing = $this->hearing($case);
        $party = $case->parties()->where('role', 'respondent')->first();
        $summons = $this->prepare($case, 'summons', ['hearing_id' => $hearing->id, 'party_id' => $party->id]);
        $this->activity($case, $summons, 'Issued');
        $this->post(route('cases.documents.services', [$case, $summons]), [
            'status' => 'Completed', 'method' => $method, 'recipient' => $recipient,
            'attempted_at' => '2026-11-27 09:00:00', 'officer' => 'Fictional Officer',
        ])->assertSessionHasNoErrors();
        $attempt = DB::table('summons_services')->sole();
        $return = $this->prepare($case, 'return', ['service_id' => $attempt->id]);
        $this->assertSame($method, $return->snapshot['service']['method']);
        $this->assertStringContainsString('I served this summons', $return->html);
        $this->assertStringContainsString('Fictional Officer', $return->html);
    }

    public function test_case_edits_preserve_removed_party_history_and_prepared_documents(): void
    {
        $case = $this->registerComplaint(true);
        $oldParty = $case->parties()->where('full_name', 'Fictional Second Respondent')->first();
        $document = $this->prepare($case, 'reklamo');
        $data = $case->only(['title', 'category_id', 'incident_location', 'complaint_description']);
        $data += ['complainant_name' => 'Fictional Complainant', 'respondent_name' => 'Fictional Respondent', 'incident_date' => '2026-11-20', 'complaint_date' => '2026-11-21'];
        $this->put(route('cases.update', $case), $data)->assertSessionHasNoErrors();
        $this->assertFalse($oldParty->fresh()->active);
        $this->assertStringContainsString('Fictional Second Respondent', $document->fresh()->html);
        $this->assertSame('Fictional Respondent', $case->fresh()->respondent_name);
        Storage::fake();
        Storage::put('cases/old.pdf', 'Previously stored attachment');
        $case->update(['supporting_document_path' => 'cases/old.pdf']);
        $data['supporting_document'] = UploadedFile::fake()->create('replacement.pdf', 8, 'application/pdf');
        $other = $this->registerComplaint();
        $data['respondents'] = [['id' => $other->parties()->where('role', 'respondent')->first()->id, 'full_name' => 'Foreign reference']];
        $this->put(route('cases.update', $case), $data)->assertSessionHasErrors('respondents');
        $this->assertSame(['cases/old.pdf'], Storage::allFiles('cases'));
        $this->assertSame('cases/old.pdf', $case->fresh()->supporting_document_path);
        $this->assertSame('Fictional Respondent', $case->fresh()->respondent_name);
    }

    public function test_hearing_and_respondent_references_must_belong_to_the_case(): void
    {
        $case = $this->registerComplaint();
        $other = $this->registerComplaint();
        $hearing = $this->hearing($case);
        $foreignHearing = $this->hearing($other);
        $foreignParty = $other->parties()->where('role', 'respondent')->first();
        $this->post(route('cases.documents.store', $case), ['type' => 'notice', 'prepared_date' => '2026-11-28', 'hearing_id' => $foreignHearing->id, ...$this->languageSelection()])->assertNotFound();
        $this->post(route('cases.documents.store', $case), ['type' => 'summons', 'prepared_date' => '2026-11-28', 'hearing_id' => $hearing->id, 'party_id' => $foreignParty->id, ...$this->languageSelection()])->assertNotFound();
        $this->assertDatabaseCount('case_documents', 0);
    }

    private function registerComplaint(bool $multiple = false): CaseModel
    {
        $this->travelTo(now()->setDate(2026, 11, 28)->setTime(12, 0));
        $this->actingAs(User::factory()->create(['role' => 'Administrator', 'status' => 'Active']));
        foreach (['document_official_name' => 'Fictional Official', 'document_official_title' => 'Punong Barangay', 'barangay_name' => 'Barangay Colorado'] as $key => $value) {
            SystemSetting::updateOrCreate(['key' => $key], ['value' => $value]);
        }
        $category = CaseCategory::firstOrCreate(['name' => 'Fictional category']);
        $data = [
            'title' => 'Fictional dispute', 'complainant_name' => 'Fictional Complainant',
            'respondent_name' => 'Fictional Respondent', 'complainant_address' => 'Purok Test 1',
            'category_id' => $category->id, 'incident_date' => '2026-11-20', 'complaint_date' => '2026-11-21',
            'incident_location' => 'Fictional location', 'complaint_description' => str_repeat('Fictional details. ', 500),
            'requested_relief' => 'Repair the fictional fence.',
        ];
        if ($multiple) {
            $data['complainants'] = [['full_name' => 'Fictional Second Complainant', 'address' => 'Purok Test 1']];
            $data['respondents'] = [['full_name' => 'Fictional Second Respondent', 'address' => 'Purok Test 2', 'capacity' => 'Representative']];
        }
        $this->post(route('cases.store'), $data)->assertSessionHasNoErrors()->assertRedirect();

        $case = CaseModel::latest('id')->firstOrFail();
        $case->forceFill(['approval_status' => null])->save();

        return $case;
    }

    #[TestWith(['Mediation'])]
    #[TestWith(['Conciliation'])]
    public function test_return_is_prepared_for_each_recipient_without_recording_service(string $hearingType): void
    {
        $case = $this->registerComplaint(true);
        $hearing = $this->hearing($case, $hearingType);
        $this->get(route('cases.show', $case))->assertOk()->assertSee('Blank service details');
        foreach ($case->parties()->where('role', 'respondent')->get() as $party) {
            $document = $this->prepare($case, 'return', ['hearing_id' => $hearing->id, 'party_id' => $party->id]);
            $this->assertSame($party->id, $document->party_id);
            $this->assertSame($hearing->id, $document->hearing_id);
            $this->assertSame($party->full_name, $document->snapshot['recipient']);
            $this->assertNull($document->snapshot['service']);
            $this->get(route('cases.documents.show', [$case, $document]))->assertOk();
        }
        $this->assertDatabaseCount('summons_services', 0);
        $this->assertDatabaseCount('case_documents', 2);
    }

    #[TestWith(['fil'])]
    #[TestWith(['tl'])]
    #[TestWith(['Tagalog'])]
    public function test_new_documents_reject_legacy_languages_but_historical_documents_remain_viewable(string $language): void
    {
        $case = $this->registerComplaint();
        $document = $this->prepare($case, 'reklamo');
        $document->update(['snapshot' => [...$document->snapshot, 'document_language' => $language], 'html' => '<p>Historical wording</p>']);
        $this->get(route('cases.documents.show', [$case, $document]))->assertOk()->assertSee('Historical wording');
        $this->post(route('cases.documents.store', $case), ['type' => 'reklamo', 'prepared_date' => '2026-11-28', ...$this->languageSelection($language)])->assertSessionHasErrors('document_language');
        $this->assertDatabaseCount('case_documents', 1);
    }

    private function hearing(CaseModel $case, string $hearingType = 'Mediation')
    {
        return $case->mediationSessions()->create(['title' => 'Fictional category', 'scheduled_at' => '2026-12-01 14:30:00', 'status' => 'Scheduled', 'hearing_type' => $hearingType]);
    }

    private function prepare(CaseModel $case, string $type, array $extra = []): CaseDocument
    {
        $settlementDetails = $type === 'settlement' ? [
            'settlement_attestor_role' => 'lupon_chairperson',
            'settlement_attestor_name' => 'Fictional Settlement Chair',
        ] : [];
        $conciliationDetails = $type === 'conciliation_notice' ? [
            'pangkat_chairperson_name' => 'Fictional Pangkat Chairperson',
        ] : [];
        $this->post(route('cases.documents.store', $case), ['type' => $type, 'prepared_date' => '2026-11-28', ...$this->languageSelection(), ...$settlementDetails, ...$conciliationDetails, ...$extra])->assertSessionHasNoErrors()->assertRedirect();

        return $case->documents()->where('type', $type)->latest('id')->firstOrFail();
    }

    private function languageSelection(string $language = 'en'): array
    {
        return ['document_language' => $language, 'document_language_confirmed' => '1'];
    }

    private function activity(CaseModel $case, CaseDocument $document, string $kind): void
    {
        $this->post(route('cases.documents.events', [$case, $document]), ['kind' => $kind, 'actual_at' => '2026-11-27 10:00:00', 'details' => 'Fictional activity confirmation', 'confirmed' => 1])->assertSessionHasNoErrors();
    }
}
