<?php

namespace Tests\Feature;

use App\Models\AnnualCasePresentation;
use App\Models\CaseCategory;
use App\Models\CaseDocument;
use App\Models\CaseModel;
use App\Models\CaseParty;
use App\Models\MediationSession;
use App\Models\Resident;
use App\Models\Resolution;
use App\Models\User;
use App\Services\AnnualPacketDocuments;
use App\Services\BuildAnnualCasePresentation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class AnnualCasePresentationTest extends TestCase
{
    use RefreshDatabase;

    public function test_packet_includes_legacy_names_for_each_side_missing_active_party_rows(): void
    {
        $case = $this->createCase('BRJ-2026-0001', '2026-04-15', 'Legacy case');
        $case->update(['respondent_name' => 'First Respondent, Second Respondent']);
        $case->parties()->create(['role' => 'respondent', 'full_name' => 'Former name', 'active' => false]);
        $user = User::factory()->create(['role' => 'Barangay Secretary', 'status' => 'Active']);
        $this->travelTo(now()->setDate(2026, 12, 13));
        $this->actingAs($user)->post(route('annual-presentations.store'), ['assessment_year' => 2026])->assertSessionHasNoErrors();
        $packet = AnnualCasePresentation::sole();
        $this->assertSame([
            ['role' => 'complainant', 'name' => 'Sample complainant'],
            ['role' => 'respondent', 'name' => 'First Respondent, Second Respondent'],
        ], $packet->snapshot['cases'][0]['parties']);
        $this->get(route('annual-presentations.show', [$packet, 'print' => 1]))->assertOk()->assertSee('First Respondent, Second Respondent');
    }

    public function test_secretary_can_save_and_reopen_a_year_snapshot_of_case_records(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 6));
        $secretary = User::factory()->create(['role' => 'Barangay Secretary', 'status' => 'Active']);
        $case = $this->createCase('BRJ-2026-0001', '2026-03-11', 'Boundary complaint');
        $case->update(['complaint_description' => "Case details <script>alert('x')</script>"]);
        CaseParty::create([
            'case_id' => $case->id,
            'role' => 'complainant',
            'full_name' => 'Jordan Rivera',
            'active' => true,
        ]);
        MediationSession::create([
            'case_id' => $case->id,
            'hearing_type' => 'Mediation',
            'title' => 'Initial session',
            'scheduled_at' => '2026-03-18 09:30:00',
            'status' => 'Completed',
        ]);
        Resolution::create([
            'case_id' => $case->id,
            'final_resolution' => 'The parties agreed on the boundary marker.',
            'settlement_date' => '2026-03-18',
            'successful_settlement' => true,
            'recorded_by' => $secretary->id,
        ]);

        $response = $this->actingAs($secretary)->post(route('annual-presentations.store'), [
            'assessment_year' => 2026,
            'performance_highlights' => 'Recorded an amicable settlement.',
        ]);
        $response->assertRedirect();

        $presentation = AnnualCasePresentation::query()->sole();
        $response->assertRedirect(route('annual-presentations.show', $presentation))
            ->assertSessionHas('success');
        $this->assertSame('LTIA Annual Case Presentation — 2026', $presentation->title);
        $this->assertSame(1, $presentation->snapshot['summary']['total_cases']);
        $this->assertSame('Jordan Rivera', $presentation->snapshot['cases'][0]['parties'][0]['name']);
        $this->assertSame('Resolved', $presentation->snapshot['cases'][0]['outcome_label']);
        $this->assertSame('2026-03-18', $presentation->snapshot['cases'][0]['outcome_date']);
        $this->assertDatabaseHas('annual_case_presentations', [
            'id' => $presentation->id,
            'prepared_by' => $secretary->id,
            'assessment_year' => 2026,
        ]);

        $this->createCase('BRJ-2026-0002', '2026-12-01', 'Case registered after the snapshot');

        $this->get(route('annual-presentations.show', $presentation))
            ->assertOk()
            ->assertSee('Print / Save as PDF')
            ->assertSee('Jordan Rivera')
            ->assertSee('Boundary complaint')
            ->assertSee('Recorded an amicable settlement.')
            ->assertSee('Outcome date')
            ->assertSee('Settled on')
            ->assertSee('LTIA')
            ->assertDontSee("<script>alert('x')</script>", false)
            ->assertDontSee('Case registered after the snapshot');
    }

    public function test_ltia_packet_records_the_date_of_an_unresolved_outcome(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 6));
        $secretary = User::factory()->create(['role' => 'Barangay Secretary', 'status' => 'Active']);
        $case = $this->createCase('BRJ-2026-0004', '2026-04-10', 'Unresolved complaint');
        Resolution::create([
            'case_id' => $case->id,
            'final_resolution' => 'The parties did not reach an agreement.',
            'unresolved_reason' => 'No settlement was reached during proceedings.',
            'settlement_date' => '2026-05-02',
            'successful_settlement' => false,
            'recorded_by' => $secretary->id,
        ]);

        $this->actingAs($secretary)->post(route('annual-presentations.store'), [
            'assessment_year' => 2026,
        ])->assertRedirect();

        $presentation = AnnualCasePresentation::query()->sole();
        $caseRecord = $presentation->snapshot['cases'][0];

        $this->assertSame('Unresolved', $caseRecord['outcome_label']);
        $this->assertSame('2026-05-02', $caseRecord['outcome_date']);
        $this->get(route('annual-presentations.show', $presentation))
            ->assertOk()
            ->assertSee('Outcome recorded on')
            ->assertSee('May 02, 2026');
    }

    public function test_saved_ltia_packet_without_outcome_date_still_renders(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 6));
        $secretary = User::factory()->create(['role' => 'Barangay Secretary', 'status' => 'Active']);
        $this->createCase('BRJ-2026-0005', '2026-04-10', 'Older saved packet case');
        $snapshot = app(BuildAnnualCasePresentation::class)->forYear(2026);
        unset($snapshot['cases'][0]['outcome_date']);
        $presentation = AnnualCasePresentation::create([
            'assessment_year' => 2026,
            'title' => 'Older saved packet',
            'snapshot' => $snapshot,
            'prepared_by' => $secretary->id,
        ]);

        $this->actingAs($secretary)->get(route('annual-presentations.show', $presentation))
            ->assertOk()
            ->assertSee('Older saved packet case')
            ->assertSee('Not recorded');
    }

    public function test_secretary_can_access_and_create_ltia_presentation_packets(): void
    {
        $secretary = User::factory()->create(['role' => 'Barangay Secretary', 'status' => 'Active']);

        $this->actingAs($secretary)
            ->get(route('annual-presentations.index'))
            ->assertOk();

        $this->actingAs($secretary)
            ->post(route('annual-presentations.store'), ['assessment_year' => now()->year])
            ->assertRedirect();

        $this->assertDatabaseHas('annual_case_presentations', [
            'assessment_year' => now()->year,
            'prepared_by' => $secretary->id,
        ]);
    }

    public function test_admin_can_create_a_prior_year_packet_and_future_year_is_rejected(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 6));
        $administrator = User::factory()->create(['role' => 'Administrator', 'status' => 'Active']);

        $this->actingAs($administrator)
            ->from(route('annual-presentations.index'))
            ->post(route('annual-presentations.store'), ['assessment_year' => 2027])
            ->assertRedirect(route('annual-presentations.index'))
            ->assertSessionHasErrors('assessment_year');

        $this->assertDatabaseCount('annual_case_presentations', 0);

        $this->actingAs($administrator)->post(route('annual-presentations.store'), [
            'assessment_year' => 2025,
            'title' => 'Prior-year records',
        ])->assertRedirect();

        $this->assertDatabaseHas('annual_case_presentations', [
            'assessment_year' => 2025,
            'title' => 'Prior-year records',
        ]);
    }

    public function test_secretary_can_see_generated_documents_without_revision_numbers_in_an_annual_packet(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 6));
        $secretary = User::factory()->create(['role' => 'Barangay Secretary', 'status' => 'Active']);
        $case = $this->createCase('BRJ-2026-0003', '2026-04-10', 'Annual packet privacy');
        $previousRevision = CaseDocument::create([
            'case_id' => $case->id,
            'type' => 'reklamo',
            'revision' => 1,
            'status' => 'Prepared',
            'snapshot' => [],
            'html' => '<p>Complaint</p>',
        ]);
        $latestRevision = CaseDocument::create([
            'case_id' => $case->id,
            'type' => 'reklamo',
            'revision' => 2,
            'status' => 'Prepared',
            'snapshot' => [],
            'html' => '<p>Updated complaint</p>',
        ]);
        $case->updates()->create(['type' => 'document', 'message' => 'Reklamo revision 2 prepared.']);
        $presentation = AnnualCasePresentation::create([
            'assessment_year' => 2026,
            'title' => 'Privacy test packet',
            'snapshot' => app(BuildAnnualCasePresentation::class)->forYear(2026),
            'prepared_by' => $secretary->id,
        ]);

        $this->actingAs($secretary)->get(route('annual-presentations.show', $presentation))
            ->assertOk()
            ->assertSee('Prepared documents')
            ->assertSee('Reklamo')
            ->assertSee('Open document')
            ->assertSee(route('cases.documents.show', [$case, $latestRevision]), false)
            ->assertDontSee(route('cases.documents.show', [$case, $previousRevision]), false)
            ->assertDontSee('revision 2');
    }

    public function test_large_packet_paginates_the_register_and_prints_every_case_in_order(): void
    {
        $user = User::factory()->create(['role' => 'Administrator', 'status' => 'Active']);
        $categories = ['Boundary', 'Property'];
        $ids = array_map(fn (string $name): int => CaseCategory::create(['name' => $name])->id, $categories);
        $rows = [];
        for ($i = 1; $i <= 300; $i++) {
            $number = sprintf('VOLUME-%04d', $i);
            $rows[] = [
                'case_number' => $number, 'title' => 'Case '.$number, 'category_id' => $ids[$i % 2],
                'case_outcome' => ['Settled', 'Unresolved', 'Pending'][$i % 3],
                'status' => 'Received', 'complaint_date' => '2025-03-01',
                'complaint_description' => $i === 1 ? str_repeat('Long narrative with details. ', 1000).'End of long narrative.' : 'Sample narrative.',
            ];
        }
        foreach (array_chunk($rows, 50) as $batch) {
            CaseModel::insert($batch);
        }
        $this->actingAs($user)->post(route('annual-presentations.store'), ['assessment_year' => 2025])->assertSessionHasNoErrors();
        $packet = AnnualCasePresentation::sole();
        $summary = $packet->snapshot['summary'];
        self::assertSame(300, $summary['total_cases']);
        self::assertSame([100, 100, 100], [$summary['resolved_cases'], $summary['unresolved_cases'], $summary['pending_or_in_progress_cases']]);
        self::assertSame(['Boundary' => 150, 'Property' => 150], $summary['categories']);
        $this->get(route('annual-presentations.show', [$packet, 'page' => 1]))->assertOk()
            ->assertSeeInOrder(['VOLUME-0001', 'VOLUME-0005'])
            ->assertSee('Showing 1–5 of 300 cases')->assertSee('aria-label="Case register pages"', false)
            ->assertSee('case_position=1', false)->assertSee('#case-register', false)
            ->assertSee('history.scrollRestoration = \'manual\'', false)
            ->assertSee('window.scrollTo({ top: position.scrollY, behavior: \'auto\' })', false);
        $this->get(route('annual-presentations.show', [$packet, 'page' => 60]))->assertOk()
            ->assertSeeInOrder(['VOLUME-0296', 'VOLUME-0300'])
            ->assertSee('Showing 296–300 of 300 cases')->assertSee('Previous page')->assertSee('aria-disabled="true" aria-label="Next page"', false);
        $independentView = $this->get(route('annual-presentations.show', [$packet, 'page' => 1, 'case_position' => 300]))
            ->assertOk()->assertSee('Case 300 of 300')->assertSee('VOLUME-0001')->assertSee('VOLUME-0300');
        $independentView->assertSee('case_position=300', false)->assertSee('#case-register', false)
            ->assertSee('case_position=299#case-details', false);
        self::assertSame(1, substr_count($independentView->getContent(), '<article '));
        $this->get(route('annual-presentations.show', [$packet, 'page' => 'bad']))
            ->assertOk()->assertSee('VOLUME-0001')->assertSee('VOLUME-0005')->assertDontSee('VOLUME-0006');
        $print = $this->get(route('annual-presentations.show', [$packet, 'print' => 1]))->assertOk()
            ->assertSeeInOrder(['VOLUME-0001', 'VOLUME-0300', 'End of long narrative.', 'VOLUME-0300']);
        self::assertSame(300, substr_count($print->getContent(), '<article '));
    }

    public function test_empty_packet_shows_zero_count_and_no_case_navigation(): void
    {
        $user = User::factory()->create(['role' => 'Administrator', 'status' => 'Active']);
        $packet = AnnualCasePresentation::create(['assessment_year' => 2025, 'title' => 'Empty', 'snapshot' => ['cases' => [], 'summary' => ['total_cases' => 0]], 'prepared_by' => $user->id]);
        $this->actingAs($user)->get(route('annual-presentations.show', [$packet, 'page' => 999, 'case_position' => 'bad']))
            ->assertOk()->assertSee('Showing 0–0 of 0 cases')->assertSee('No cases were recorded for this year.');
    }

    public function test_packet_authentication_and_authorization_remain_enforced(): void
    {
        $admin = User::factory()->create(['role' => 'Administrator', 'status' => 'Active']);
        $packet = AnnualCasePresentation::create(['assessment_year' => 2025, 'title' => 'Private packet', 'snapshot' => ['cases' => [], 'summary' => []], 'prepared_by' => $admin->id]);
        auth()->logout();
        $this->get(route('annual-presentations.show', $packet))->assertRedirect();
        $staff = User::factory()->create(['role' => 'Lupon Member', 'status' => 'Active']);
        $this->actingAs($staff)->get(route('annual-presentations.show', $packet))->assertForbidden();
    }

    public function test_new_packet_lists_prepared_and_unprepared_applicable_documents_without_writing_on_view(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 13));
        $secretary = User::factory()->create(['role' => 'Barangay Secretary', 'status' => 'Active']);
        $case = $this->createCase('BRJ-2026-0090', '2026-04-10', 'Document visibility');
        MediationSession::create(['case_id' => $case->id, 'hearing_type' => 'Mediation', 'title' => 'Initial session', 'scheduled_at' => '2026-04-15 09:00:00', 'status' => 'Scheduled']);
        $older = CaseDocument::create(['case_id' => $case->id, 'type' => 'reklamo', 'revision' => 1, 'status' => 'Prepared', 'snapshot' => [], 'html' => '<p>Old</p>']);
        $latest = CaseDocument::create(['case_id' => $case->id, 'type' => 'reklamo', 'revision' => 2, 'status' => 'Prepared', 'snapshot' => [], 'html' => '<p>Latest</p>']);
        $this->actingAs($secretary)->post(route('annual-presentations.store'), ['assessment_year' => 2026])->assertRedirect();
        $packet = AnnualCasePresentation::sole();
        $beforeCount = CaseDocument::query()->count();
        $response = $this->get(route('annual-presentations.show', $packet))->assertOk()
            ->assertSee('Prepared documents')->assertSee('Not Prepared')
            ->assertSee(route('cases.documents.show', [$case, $latest]), false)
            ->assertDontSee(route('cases.documents.show', [$case, $older]), false);
        self::assertSame(1, substr_count($response->getContent(), 'Reklamo'));
        self::assertSame($beforeCount, CaseDocument::query()->count());
    }

    public function test_applicable_packet_previews_use_saved_data_and_preserve_prepared_content_without_writes(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 13));
        $user = User::factory()->create(['role' => 'Barangay Secretary', 'status' => 'Active']);
        $case = $this->createCase('SNAPSHOT-1', '2026-04-10', 'Saved case title');
        $case->documents()->create(['type' => 'reklamo', 'revision' => 1, 'status' => 'Issued', 'snapshot' => [], 'html' => '<p>Original saved complaint content</p>']);
        $this->actingAs($user)->post(route('annual-presentations.store'), ['assessment_year' => 2026])->assertRedirect();
        $packet = AnnualCasePresentation::sole();
        $raw = $packet->getRawOriginal('snapshot');
        $case->update(['title' => 'LIVE TITLE MUST NOT APPEAR', 'complaint_description' => 'LIVE PRIVATE CHANGES']);
        $case->documents()->where('type', 'reklamo')->update(['html' => '<p>Live changed content</p>']);
        $catalog = app(AnnualPacketDocuments::class)->catalog($packet->snapshot['cases'][0]);
        $this->assertCount(1, $catalog);
        foreach ($catalog as $index => $document) {
            $response = $this->get(route('annual-presentations.documents.show', [$packet, 0, $index]))->assertOk()->assertDontSee('LIVE PRIVATE CHANGES')->assertDontSee('LIVE TITLE MUST NOT APPEAR');
            if ($document['type'] === 'reklamo') {
                $response->assertSee('Original saved complaint content')->assertDontSee('Live changed content');
            } else {
                $response->assertSee('AUTO-FILLED DRAFT');
                $this->get(route('annual-presentations.documents.show', [$packet, 0, $index, 'document_language' => 'ceb']))->assertOk();
            }
        }
        $this->assertSame($raw, $packet->fresh()->getRawOriginal('snapshot'));
        $this->assertDatabaseCount('case_documents', 1);
        $this->assertDatabaseCount('case_certificates', 0);
        $this->assertDatabaseCount('summons_services', 0);
        $this->get(route('annual-presentations.documents.show', [$packet, 99, 0]))->assertNotFound();
        $this->get(route('annual-presentations.documents.show', [$packet, 0, 99]))->assertNotFound();
        $this->get(route('annual-presentations.documents.show', [$packet, 0, 0, 'document_language' => 'fil']))->assertSessionHasErrors('document_language');
        $this->actingAs(User::factory()->create(['role' => 'Lupon Member', 'status' => 'Active']))->get(route('annual-presentations.documents.show', [$packet, 0, 0]))->assertForbidden();
    }

    public function test_legacy_packets_only_show_provable_stages_using_captured_fields(): void
    {
        $user = User::factory()->create(['role' => 'Administrator', 'status' => 'Active']);
        $case = $this->createCase('LEGACY-DRAFT-1', '2026-04-10', 'Legacy captured title');
        $snapshot = app(BuildAnnualCasePresentation::class)->forYear(2026);
        unset($snapshot['cases'][0]['applicable_documents'], $snapshot['cases'][0]['certificate_forms']);
        $snapshot['cases'][0]['documents'] = [['id' => 999, 'type' => 'reklamo', 'revision' => 1, 'status' => 'Prepared']];
        $packet = AnnualCasePresentation::create(['assessment_year' => 2026, 'title' => 'Legacy packet', 'snapshot' => $snapshot, 'prepared_by' => $user->id]);
        $raw = $packet->getRawOriginal('snapshot');
        $case->update(['title' => 'Current live title']);
        $catalog = app(AnnualPacketDocuments::class)->catalog($snapshot['cases'][0]);
        $this->assertCount(1, $catalog);
        foreach ($catalog as $index => $document) {
            $response = $this->actingAs($user)->get(route('annual-presentations.documents.show', [$packet, 0, $index]))->assertOk()->assertDontSee('Current live title');
            if ($document['type'] === 'reklamo') {
                $response->assertSee('Saved original content was not captured');
            }
        }
        $this->assertSame($raw, $packet->fresh()->getRawOriginal('snapshot'));
        $this->assertDatabaseCount('case_documents', 0);
    }

    public function test_packet_keeps_recipient_hearing_and_service_attempt_instances_separate(): void
    {
        $user = User::factory()->create(['role' => 'Administrator', 'status' => 'Active']);
        $case = $this->createCase('MULTI-1', '2026-04-10', 'Multiple recipients');
        $firstParty = $case->parties()->create(['role' => 'respondent', 'full_name' => 'First captured respondent', 'address' => 'Captured address', 'active' => true]);
        $case->parties()->create(['role' => 'respondent', 'full_name' => 'Second captured respondent', 'active' => true]);
        $firstHearing = $case->mediationSessions()->create(['title' => 'First', 'hearing_type' => 'Mediation', 'scheduled_at' => '2026-04-12 09:00:00', 'status' => 'Scheduled']);
        $case->mediationSessions()->create(['title' => 'Second', 'hearing_type' => 'Conciliation', 'scheduled_at' => '2026-04-18 10:00:00', 'status' => 'Scheduled']);
        foreach ([1, 2] as $revision) {
            $summons = $case->documents()->create(['type' => 'summons', 'hearing_id' => $firstHearing->id, 'party_id' => $firstParty->id, 'revision' => $revision, 'status' => 'Issued', 'snapshot' => ['recipient' => $firstParty->full_name], 'html' => '<p>Saved summons '.$revision.'</p>']);
        }
        foreach (['First officer', 'Second officer'] as $officer) {
            DB::table('summons_services')->insert(['case_id' => $case->id, 'case_document_id' => $summons->id, 'hearing_id' => $firstHearing->id, 'party_id' => $firstParty->id, 'status' => 'Completed', 'method' => 'personal', 'attempted_at' => '2026-04-11 09:00:00', 'officer' => $officer]);
        }
        $packet = AnnualCasePresentation::create(['assessment_year' => 2026, 'title' => 'Multiple contexts', 'snapshot' => app(BuildAnnualCasePresentation::class)->forYear(2026), 'prepared_by' => $user->id]);
        $catalog = collect(app(AnnualPacketDocuments::class)->catalog($packet->snapshot['cases'][0]));
        $this->assertCount(4, $catalog->where('type', 'summons'));
        $this->assertCount(6, $catalog->where('type', 'return'));
        $this->assertSame(2, $catalog->where('type', 'summons')->where('id', $summons->id)->sole()['revision']);
        foreach ($catalog->where('type', 'return')->filter(fn ($document) => ! empty($document['service_id'])) as $index => $document) {
            $this->actingAs($user)->get(route('annual-presentations.documents.show', [$packet, 0, $index]))->assertOk()->assertSee($document['service_id'] === 1 ? 'First officer' : 'Second officer');
        }
        $this->assertDatabaseCount('case_documents', 2);
        $this->assertDatabaseCount('summons_services', 2);
    }

    #[TestWith(['registered'])]
    #[TestWith(['mediation'])]
    #[TestWith(['mediation-settled'])]
    #[TestWith(['conciliation'])]
    #[TestWith(['conciliation-settled'])]
    #[TestWith(['unsuccessful-conciliation'])]
    #[TestWith(['repudiated'])]
    #[TestWith(['no-show-unreviewed'])]
    #[TestWith(['no-show-reviewed'])]
    #[TestWith(['unresolved-status-only'])]
    public function test_packet_visibility_follows_captured_proceedings_instead_of_document_preparation(string $stage): void
    {
        $user = User::factory()->create(['role' => 'Administrator', 'status' => 'Active']);
        $case = $this->createCase('STAGE-1', '2026-04-10', 'Stage case');
        $case->parties()->create(['role' => 'respondent', 'full_name' => 'Captured respondent', 'active' => true]);
        $expected = ['reklamo'];
        if (! in_array($stage, ['registered', 'unresolved-status-only'], true)) {
            $case->mediationSessions()->create(['title' => 'Mediation', 'hearing_type' => 'Mediation', 'scheduled_at' => '2026-04-12 09:00:00', 'status' => 'Completed']);
            $expected = [...$expected, 'notice', 'summons', 'return'];
        }
        if (in_array($stage, ['conciliation', 'conciliation-settled', 'unsuccessful-conciliation', 'no-show-unreviewed', 'no-show-reviewed'], true)) {
            $case->mediationSessions()->create(['title' => 'Conciliation', 'hearing_type' => 'Conciliation', 'scheduled_at' => '2026-04-19 09:00:00', 'status' => str_starts_with($stage, 'no-show') ? 'No-show' : 'Completed']);
            $case->update(['status' => 'Under Conciliation']);
            $expected[] = 'conciliation_notice';
        }
        if (in_array($stage, ['mediation-settled', 'conciliation-settled', 'repudiated'], true)) {
            $case->resolution()->create(['successful_settlement' => true, 'settlement_agreement' => 'Captured agreement', 'final_resolution' => 'Settled', 'settlement_date' => '2026-04-20']);
            $expected[] = 'settlement';
        }
        if ($stage === 'unsuccessful-conciliation') {
            $case->outcomes()->create(['outcome_date' => '2026-04-20', 'reason' => 'No agreement after conciliation']);
            $expected[] = 'unsuccessful_conciliation';
        }
        if (in_array($stage, ['repudiated', 'no-show-reviewed'], true)) {
            $type = $stage === 'repudiated' ? 'repudiated_settlement' : 'respondent_nonappearance';
            $case->certificates()->create(['status' => 'Eligibility Reviewed', 'eligibility_verified' => true, 'eligibility_verified_at' => now(), 'eligibility_verified_by' => $user->id,
                'template_snapshot' => json_encode(['certificate_type' => $type, 'basis_details' => 'Authorized review of the recorded procedural facts.']), 'rendered_text' => '']);
            $expected[] = $type;
        }
        if ($stage === 'unresolved-status-only') {
            $case->update(['status' => 'Unresolved', 'case_outcome' => 'Unresolved']);
        }
        $case->updates()->create(['type' => 'note', 'message' => 'Execution may be considered in future; no proceeding initiated.']);
        $snapshot = app(BuildAnnualCasePresentation::class)->forYear(2026);
        $packet = AnnualCasePresentation::create(['assessment_year' => 2026, 'title' => 'Stage packet', 'snapshot' => $snapshot, 'prepared_by' => $user->id]);
        $raw = $packet->getRawOriginal('snapshot');
        $catalog = collect(app(AnnualPacketDocuments::class)->catalog($snapshot['cases'][0]));
        $this->assertEqualsCanonicalizing($expected, $catalog->where('historical', false)->pluck('type')->unique()->values()->all());
        $this->assertCount(0, $catalog->where('historical', true));
        foreach ($catalog as $index => $document) {
            $this->actingAs($user)->get(route('annual-presentations.documents.show', [$packet, 0, $index]))->assertOk()->assertSee('AUTO-FILLED DRAFT');
        }
        $case->update(['status' => 'Received']);
        $this->get(route('annual-presentations.show', [$packet, 'print' => 1]))->assertOk();
        $this->assertSame($raw, $packet->fresh()->getRawOriginal('snapshot'));
        $this->assertDatabaseCount('case_documents', 0);
    }

    public function test_cancelled_hearing_documents_are_preserved_in_history_and_remain_previewable(): void
    {
        $user = User::factory()->create(['role' => 'Administrator', 'status' => 'Active']);
        $case = $this->createCase('CANCELLED-1', '2026-04-10', 'Rescheduled case');
        $cancelled = $case->mediationSessions()->create(['title' => 'Cancelled conciliation', 'hearing_type' => 'Conciliation', 'scheduled_at' => '2026-04-12 09:00:00', 'status' => 'Cancelled']);
        $case->documents()->create(['type' => 'conciliation_notice', 'hearing_id' => $cancelled->id, 'revision' => 1, 'status' => 'Issued', 'snapshot' => [], 'html' => '<p>Historical conciliation notice</p>']);
        $packet = AnnualCasePresentation::create(['assessment_year' => 2026, 'title' => 'Cancelled hearing packet', 'snapshot' => app(BuildAnnualCasePresentation::class)->forYear(2026), 'prepared_by' => $user->id]);
        $catalog = collect(app(AnnualPacketDocuments::class)->catalog($packet->snapshot['cases'][0]));
        $this->assertSame(['reklamo'], $catalog->where('historical', false)->pluck('type')->all());
        $historical = $catalog->where('historical', true);
        $this->assertCount(1, $historical);
        $this->actingAs($user)->get(route('annual-presentations.documents.show', [$packet, 0, $historical->keys()->first()]))->assertOk()->assertSee('Historical conciliation notice');
        $this->get(route('annual-presentations.show', $packet))->assertOk()->assertSee('Historical Documents');
        $this->assertDatabaseCount('case_documents', 1);
    }

    private function createCase(string $caseNumber, string $complaintDate, string $title): CaseModel
    {
        $resident = Resident::create([
            'full_name' => 'Sample complainant',
            'address' => 'Barangay Colorado',
        ]);
        $category = CaseCategory::query()->firstOrCreate(['name' => 'Boundary Dispute']);

        return CaseModel::create([
            'case_number' => $caseNumber,
            'title' => $title,
            'complainant_id' => $resident->id,
            'category_id' => $category->id,
            'status' => 'Received',
            'incident_date' => $complaintDate,
            'complaint_date' => $complaintDate,
            'incident_location' => 'Barangay Colorado',
            'complaint_description' => 'A recorded complaint narrative.',
        ]);
    }
}
