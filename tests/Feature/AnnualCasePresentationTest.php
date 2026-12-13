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
use App\Services\BuildAnnualCasePresentation;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
