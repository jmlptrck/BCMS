<?php

namespace Tests\Feature;

use App\Models\AnnualCasePresentation;
use App\Models\CaseCategory;
use App\Models\CaseModel;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Native\Desktop\Facades\System;
use Tests\TestCase;

class OfficialBookOfCasesTest extends TestCase
{
    use RefreshDatabase;

    private function secretary(): User
    {
        return User::factory()->create(['role' => 'Barangay Secretary', 'status' => 'Active']);
    }

    private function caseRecord(User $user, array $attributes = []): CaseModel
    {
        return CaseModel::create(array_replace(['case_number' => CaseModel::generateCaseNumber(), 'title' => 'Juan vs. Pedro', 'complainant_name' => 'Juan', 'respondent_name' => 'Pedro', 'category_id' => CaseCategory::firstOrCreate(['name' => 'Boundary Dispute'], ['is_active' => true])->id, 'complaint_date' => '2026-01-05', 'complaint_description' => 'Recorded dispute', 'created_by' => $user->id], $attributes));
    }

    public function test_registration_populates_one_entry_with_optional_classification_and_no_reference_fields(): void
    {
        $user = $this->secretary();
        $category = CaseCategory::create(['name' => 'Property', 'is_active' => true]);
        $this->actingAs($user)->get(route('cases.create'))->assertOk()->assertSee('Official Receipt Number')->assertDontSee('official_register[reference]', false);
        $this->post(route('cases.store'), ['complainant_name' => 'Maria', 'respondent_name' => 'Jose', 'category_id' => $category->id, 'complaint_date' => '2026-01-03', 'complaint_description' => 'Boundary', 'official_register' => ['receipt' => 'OR-001', 'nature' => 'Civil']])->assertSessionHasNoErrors()->assertRedirect();
        $case = CaseModel::sole();
        $this->get(route('official-book.index'))->assertOk()->assertViewHas('entries', fn ($entries) => $entries->total() === 1 && $entries[0]['title'] === 'Maria vs. Jose' && $entries[0]['civil'] === 'Yes' && $entries[0]['receipt'] === 'OR-001');
        $this->get(route('official-book.show', $case))->assertOk()->assertSee('Maria')->assertSee('Jose')->assertSee('name="receipt"', false)->assertSee('name="nature"', false);
        $this->assertDatabaseCount('cases', 1);
    }

    public function test_pagination_filters_ordering_empty_and_invalid_pages(): void
    {
        $user = $this->secretary();
        $this->actingAs($user)->get(route('official-book.index'))->assertOk()->assertSee('No cases match');
        for ($i = 1; $i <= 12; $i++) {
            $this->caseRecord($user, ['title' => 'Register '.$i, 'official_register' => ['nature' => $i === 12 ? 'Criminal' : 'Civil', 'actions' => $i === 12 ? ['Dismissed' => '2026-01-07'] : []]]);
        }
        $this->get(route('official-book.index'))->assertOk()->assertViewHas('entries', fn ($entries) => $entries->count() === 10 && $entries[0]['title'] === 'Register 1' && $entries->total() === 12);
        $this->get(route('official-book.index', ['page' => 2]))->assertOk()->assertViewHas('entries', fn ($entries) => $entries->count() === 2 && $entries[0]['title'] === 'Register 11');
        foreach (['invalid', -1, ['malformed']] as $page) {
            $this->get(route('official-book.index', ['page' => $page]))->assertOk()->assertViewHas('entries', fn ($entries) => $entries->currentPage() === 1);
        }
        $this->get(route('official-book.index', ['page' => 999]))->assertOk()->assertViewHas('entries', fn ($entries) => $entries->currentPage() === 2);
        $this->get(route('official-book.index', ['year' => 2026, 'nature' => 'Criminal', 'action' => 'Dismissed', 'outcome' => 'Pending', 'search' => 'Register 12', 'from' => '2026-01-01', 'to' => '2026-01-31']))->assertOk()->assertViewHas('entries', fn ($entries) => $entries->total() === 1);
        $this->get(route('official-book.index', ['year' => 2025]))->assertOk()->assertViewHas('entries', fn ($entries) => $entries->isEmpty());
        $this->get(route('official-book.index', ['from' => '2026-03-01', 'to' => '2026-01-01']))->assertSessionHasErrors('to');
        $this->get(route('official-book.index', ['nature' => 'Invented']))->assertSessionHasErrors('nature');
    }

    public function test_prepared_documents_and_scheduled_hearings_do_not_create_actual_events(): void
    {
        $user = $this->secretary();
        $case = $this->caseRecord($user);
        $hearing = $case->mediationSessions()->create(['title' => 'Recorded hearing', 'hearing_type' => 'Mediation', 'scheduled_at' => '2026-01-07 09:00:00', 'status' => 'Scheduled', 'created_by' => $user->id]);
        $doc = $case->documents()->create(['hearing_id' => $hearing->id, 'type' => 'summons', 'revision' => 1, 'status' => 'Prepared', 'snapshot' => [], 'html' => 'Original', 'prepared_by' => $user->id]);
        $case->certificates()->create(['template_snapshot' => 'Original template', 'rendered_text' => 'Original certificate', 'status' => 'Draft', 'prepared_by' => $user->id, 'prepared_at' => now()]);
        $this->actingAs($user)->get(route('official-book.show', $case))->assertOk()->assertViewHas('entry', fn ($entry) => $entry['summons_issued'] === null && $entry['first_hearing'] === null && $entry['final_hearing'] === null && $entry['actions'] === [] && $entry['compliance'] === null);
        DB::table('document_events')->insert(['case_document_id' => $doc->id, 'kind' => 'Issued', 'details' => json_encode(['actual_at' => '2026-01-06 10:00:00']), 'recorded_by' => $user->id, 'created_at' => now(), 'updated_at' => now()]);
        $this->get(route('official-book.show', $case))->assertOk()->assertViewHas('entry', fn ($entry) => $entry['summons_issued'] === '2026-01-06');
        $this->assertDatabaseCount('case_documents', 1);
        $this->assertDatabaseCount('document_events', 1);
        $certificate = $case->certificates()->first();
        $certificate->update(['status' => 'Issued', 'issued_by' => $user->id, 'issued_at' => '2026-01-09 10:00:00']);
        $this->get(route('official-book.show', $case))->assertOk()->assertViewHas('entry', fn ($entry) => $entry['certified'] === '2026-01-09');
        $this->put(route('official-book.update', $case), ['confirmed' => 1, 'actions' => ['Certified' => '2026-01-08']])->assertSessionHasErrors('actions');
    }

    public function test_actual_hearings_actions_execution_remarks_and_audits_preserve_other_records(): void
    {
        $user = $this->secretary();
        $case = $this->caseRecord($user);
        $first = $case->mediationSessions()->create(['title' => 'Recorded hearing', 'hearing_type' => 'Mediation', 'scheduled_at' => '2026-01-07 09:00:00', 'status' => 'Completed', 'created_by' => $user->id]);
        $last = $case->mediationSessions()->create(['title' => 'Recorded hearing', 'hearing_type' => 'Conciliation', 'scheduled_at' => '2026-01-12 09:00:00', 'status' => 'Completed', 'created_by' => $user->id]);
        $case->resolution()->create(['settlement_date' => '2026-01-12', 'successful_settlement' => true, 'settlement_agreement' => 'Original agreement', 'final_resolution' => 'Settled', 'recorded_by' => $user->id]);
        $before = DB::table('mediation_sessions')->get()->toJson();
        $this->actingAs($user)->from(route('official-book.show', $case))->put(route('official-book.update', $case), ['confirmed' => 1, 'receipt' => 'OR-22', 'nature' => 'Civil', 'hearings' => [$first->id => '2026-01-08', $last->id => '2026-01-13'], 'final_hearing_id' => $last->id, 'actions' => ['Arbitrated' => '2026-01-14', 'Repudiated' => '2026-01-15'], 'execution' => ['method' => 'By the Lupon', 'motion_filed' => '2026-01-16', 'motion_hearing' => '2026-01-17', 'execution_notice' => '2026-01-18', 'compliance' => '2026-01-19'], 'remarks' => '<script>alert(1)</script>'])->assertRedirect()->assertSessionHasNoErrors()->assertSessionHas('success');
        $this->get(route('official-book.show', $case))->assertOk()->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', false)->assertDontSee('<script>alert(1)</script>', false)->assertViewHas('entry', fn ($entry) => $entry['first_hearing'] === '2026-01-08' && $entry['final_hearing'] === '2026-01-13' && $entry['mediated'] === '2026-01-08' && $entry['conciliated'] === '2026-01-13' && $entry['arbitrated'] === '2026-01-14' && $entry['repudiated'] === '2026-01-15' && $entry['lupon'] === 'Yes' && $entry['compliance'] === '2026-01-19' && $entry['outcome'] === 'Resolved');
        $this->assertSame($before, DB::table('mediation_sessions')->get()->toJson());
        $this->assertDatabaseHas('case_updates', ['case_id' => $case->id, 'type' => 'case']);
        $this->assertDatabaseHas('maintenance_activities', ['event' => 'Official Book corrected']);
        $this->assertSame('Original agreement', $case->resolution->settlement_agreement);
        $this->assertSame([], DB::select('PRAGMA foreign_key_check'));
    }

    public function test_confirmed_hearing_membership_future_dates_and_execution_sequence_are_validated(): void
    {
        $user = $this->secretary();
        $case = $this->caseRecord($user);
        $other = $this->caseRecord($user);
        $hearing = $other->mediationSessions()->create(['title' => 'Recorded hearing', 'status' => 'Completed', 'scheduled_at' => now(), 'created_by' => $user->id]);
        $this->actingAs($user)->put(route('official-book.update', $case), ['remarks' => 'Test'])->assertSessionHasErrors('confirmed');
        $this->put(route('official-book.update', $case), ['confirmed' => 1, 'hearings' => [$hearing->id => '2026-01-05']])->assertSessionHasErrors('hearings');
        $this->put(route('official-book.update', $case), ['confirmed' => 1, 'final_hearing_id' => $hearing->id])->assertSessionHasErrors('final_hearing_id');
        $this->put(route('official-book.update', $case), ['confirmed' => 1, 'actions' => ['Arbitrated' => '2200-01-01']])->assertSessionHasErrors('actions.Arbitrated');
        $this->put(route('official-book.update', $case), ['confirmed' => 1, 'execution' => ['motion_filed' => '2026-01-09', 'motion_hearing' => '2026-01-08']])->assertSessionHasErrors('execution.motion_hearing');
        $this->assertNull($case->fresh()->official_register);
        $this->assertDatabaseCount('maintenance_activities', 0);
    }

    public function test_print_and_real_xlsx_include_all_filtered_records_not_only_current_page(): void
    {
        $user = $this->secretary();
        for ($i = 1; $i <= 12; $i++) {
            $this->caseRecord($user, ['title' => 'Printed case '.$i]);
        }
        $this->actingAs($user)->get(route('official-book.export', ['format' => 'print', 'page' => 2, 'year' => 2026]))->assertOk()->assertSee('Printed case 1')->assertSee('Printed case 12')->assertSee('Action Taken')->assertSee('Execution')->assertDontSee('Reference: Personal');
        $response = $this->get(route('official-book.export', ['format' => 'xlsx', 'year' => 2026]))->assertOk()->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        $path = tempnam(sys_get_temp_dir(), 'book-test-');
        try {
            file_put_contents($path, $response->getContent());
            $zip = new \ZipArchive;
            $this->assertTrue($zip->open($path));
            foreach (['[Content_Types].xml', '_rels/.rels', 'xl/workbook.xml', 'xl/_rels/workbook.xml.rels', 'xl/styles.xml'] as $part) {
                $this->assertNotFalse(simplexml_load_string($zip->getFromName($part)), $part.' must be a valid spreadsheet XML part.');
            }
            $xml = $zip->getFromName('xl/worksheets/sheet1.xml');
            $this->assertNotFalse(simplexml_load_string($xml));
            $this->assertStringContainsString('Printed case 12', $xml);
            $this->assertStringContainsString('Official Receipt Number', $xml);
            $zip->close();
        } finally {
            unlink($path);
        }
        $this->get(route('official-book.export', ['format' => 'pdf']))->assertOk()->assertSee('Print / Save as PDF');
    }

    public function test_native_pdf_uses_existing_offline_renderer(): void
    {
        $case = $this->caseRecord($this->secretary());
        config(['nativephp.running' => true]);
        System::shouldReceive('printToPDF')->once()->withArgs(fn ($html, $options) => str_contains($html, $case->case_number) && $options['landscape'])->andReturn(base64_encode('%PDF-1.7 test'));
        $this->actingAs($case->creator)->get(route('official-book.export', ['format' => 'pdf']))->assertOk()->assertHeader('Content-Type', 'application/pdf')->assertContent('%PDF-1.7 test');
    }

    public function test_native_pdf_renderer_failure_has_a_safe_print_fallback(): void
    {
        config(['nativephp.running' => true]);
        System::shouldReceive('printToPDF')->once()->andThrow(new \RuntimeException('Unavailable native renderer'));
        $this->actingAs($this->secretary())->get(route('official-book.export', ['format' => 'pdf']))->assertStatus(503)->assertSee('Open Print register and choose Save as PDF.')->assertDontSee('Unavailable native renderer');
    }

    public function test_ltia_register_snapshot_is_optional_and_immutable_after_corrections_or_deletion(): void
    {
        $user = $this->secretary();
        $case = $this->caseRecord($user, ['official_register' => ['receipt' => 'Original OR', 'nature' => 'Civil']]);
        $this->actingAs($user)->post(route('annual-presentations.store'), ['assessment_year' => 2026, 'include_official_book' => 1])->assertSessionHasNoErrors();
        $packet = AnnualCasePresentation::sole();
        $raw = $packet->getRawOriginal('snapshot');
        $this->assertSame('Original OR', $packet->snapshot['official_book'][0]['receipt']);
        $this->put(route('official-book.update', $case), ['confirmed' => 1, 'receipt' => 'Corrected OR'])->assertSessionHasNoErrors();
        $case->delete();
        $this->get(route('official-book.index'))->assertOk()->assertViewHas('entries', fn ($entries) => $entries->total() === 0);
        $this->get(route('official-book.show', $case))->assertNotFound();
        $this->get(route('annual-presentations.show', [$packet, 'print' => 1]))->assertOk()->assertSee('Original OR');
        $this->assertSame($raw, $packet->fresh()->getRawOriginal('snapshot'));
        $case->restore();
        $this->get(route('official-book.index'))->assertOk()->assertViewHas('entries', fn ($entries) => $entries->total() === 1);
        $this->post(route('annual-presentations.store'), ['assessment_year' => 2026])->assertSessionHasNoErrors();
        $this->assertArrayNotHasKey('official_book', AnnualCasePresentation::latest('id')->first()->snapshot);
    }

    public function test_authorization_protects_reads_exports_and_corrections(): void
    {
        $admin = User::factory()->create(['role' => 'Administrator', 'status' => 'Active']);
        $case = $this->caseRecord($admin);
        $this->get(route('official-book.index'))->assertRedirect(route('login'));
        $this->get(route('official-book.export', ['format' => 'xlsx']))->assertRedirect(route('login'));
        $inactive = User::factory()->create(['role' => 'Administrator', 'status' => 'Inactive']);
        $this->actingAs($inactive)->get(route('official-book.index'))->assertForbidden();
        $member = User::factory()->create(['role' => 'Lupon Member', 'status' => 'Active']);
        $this->actingAs($member)->get(route('official-book.show', $case))->assertOk()->assertDontSee('Save register information');
        $this->put(route('official-book.update', $case), ['confirmed' => 1, 'remarks' => 'Unauthorized'])->assertForbidden();
        $this->actingAs($admin)->put(route('official-book.update', $case), ['confirmed' => 1, 'remarks' => 'Authorized'])->assertSessionHasNoErrors();
        $this->assertSame('Authorized', $case->fresh()->official_register['remarks']);
    }

    public function test_editing_case_classification_preserves_register_events(): void
    {
        $user = $this->secretary();
        $case = $this->caseRecord($user, ['official_register' => ['receipt' => 'Old', 'remarks' => 'Keep', 'execution' => ['method' => 'Voluntary', 'compliance' => '2026-01-10']]]);
        $this->actingAs($user)->put(route('cases.update', $case), ['complainant_name' => 'Changed', 'respondent_name' => 'Pedro', 'category_id' => $case->category_id, 'complaint_date' => '2026-01-05', 'complaint_description' => 'Updated description', 'official_register' => ['receipt' => 'New', 'nature' => 'Others']])->assertSessionHasNoErrors();
        $case->refresh();
        $this->assertSame('Keep', $case->official_register['remarks']);
        $this->assertSame('2026-01-10', $case->official_register['execution']['compliance']);
        $this->assertSame('New', $case->official_register['receipt']);
        $this->assertDatabaseCount('cases', 1);
        $this->assertSame([], DB::select('PRAGMA foreign_key_check'));
    }

    public function test_nullable_migration_preserves_existing_data_and_blocks_discarding_recorded_metadata(): void
    {
        $case = $this->caseRecord($this->secretary());
        $original = DB::table('cases')->find($case->id);
        $migration = require database_path('migrations/2026_12_13_162215_add_official_register_to_cases_table.php');
        $migration->down();
        $migration->up();
        $after = DB::table('cases')->find($case->id);
        foreach ((array) $original as $key => $value) {
            $this->assertSame($value, $after->{$key});
        }
        $case->update(['official_register' => ['remarks' => 'Retain permanently']]);
        try {
            $migration->down();
            $this->fail('Rollback must not discard recorded metadata.');
        } catch (\RuntimeException $exception) {
            $this->assertStringContainsString('Preserve recorded Official Book information', $exception->getMessage());
        }
        $this->assertSame('Retain permanently', $case->fresh()->official_register['remarks']);
        $this->assertSame([], DB::select('PRAGMA foreign_key_check'));
    }
}
