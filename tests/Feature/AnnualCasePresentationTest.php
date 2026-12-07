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

    public function test_captain_can_save_and_reopen_a_year_snapshot_of_case_records(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 6));
        $captain = User::factory()->create(['role' => 'Barangay Captain', 'status' => 'Active']);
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
            'location' => 'Barangay Hall',
            'status' => 'Completed',
        ]);
        Resolution::create([
            'case_id' => $case->id,
            'final_resolution' => 'The parties agreed on the boundary marker.',
            'settlement_date' => '2026-03-18',
            'successful_settlement' => true,
            'recorded_by' => $captain->id,
        ]);

        $response = $this->actingAs($captain)->post(route('annual-presentations.store'), [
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
        $this->assertDatabaseHas('annual_case_presentations', [
            'id' => $presentation->id,
            'prepared_by' => $captain->id,
            'assessment_year' => 2026,
        ]);

        $this->createCase('BRJ-2026-0002', '2026-12-01', 'Case registered after the snapshot');

        $this->get(route('annual-presentations.show', $presentation))
            ->assertOk()
            ->assertSee('Print / Save as PDF')
            ->assertSee('Jordan Rivera')
            ->assertSee('Boundary complaint')
            ->assertSee('Recorded an amicable settlement.')
            ->assertSee('LTIA')
            ->assertDontSee("<script>alert('x')</script>", false)
            ->assertDontSee('Case registered after the snapshot');
    }

    public function test_secretary_cannot_access_or_create_ltia_presentation_packets(): void
    {
        $secretary = User::factory()->create(['role' => 'Barangay Secretary', 'status' => 'Active']);

        $this->actingAs($secretary)
            ->get(route('annual-presentations.index'))
            ->assertForbidden();

        $this->actingAs($secretary)
            ->post(route('annual-presentations.store'), ['assessment_year' => 2026])
            ->assertForbidden();

        $this->assertDatabaseCount('annual_case_presentations', 0);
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

    public function test_captain_cannot_see_document_revisions_in_an_annual_packet(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 6));
        $captain = User::factory()->create(['role' => 'Barangay Captain', 'status' => 'Active']);
        $case = $this->createCase('BRJ-2026-0003', '2026-04-10', 'Annual packet privacy');
        CaseDocument::create([
            'case_id' => $case->id,
            'type' => 'reklamo',
            'revision' => 2,
            'status' => 'Prepared',
            'snapshot' => [],
            'html' => '<p>Complaint</p>',
        ]);
        $case->updates()->create(['type' => 'document', 'message' => 'Reklamo revision 2 prepared.']);
        $presentation = AnnualCasePresentation::create([
            'assessment_year' => 2026,
            'title' => 'Privacy test packet',
            'snapshot' => app(BuildAnnualCasePresentation::class)->forYear(2026),
            'prepared_by' => $captain->id,
        ]);

        $this->actingAs($captain)->get(route('annual-presentations.show', $presentation))
            ->assertOk()
            ->assertDontSee('Prepared documents')
            ->assertDontSee('revision 2');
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
