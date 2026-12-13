<?php

namespace Tests\Feature;

use App\Models\CaseCategory;
use App\Models\CaseCertificate;
use App\Models\CaseModel;
use App\Models\Resident;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

class CertificateDocumentTest extends TestCase
{
    use RefreshDatabase;

    public function test_cfa_draft_and_document_use_manually_entered_names_without_resident_links(): void
    {
        $user = $this->authorizedCertificateUser();
        $case = $this->createCaseWithFinalOutcome();
        $case->update([
            'complainant_id' => null,
            'complainant_name' => 'Manual Complainant',
            'respondent_name' => 'Manual Respondent',
        ]);
        $certificate = $this->prepareCertificate($user, $case);
        $this->assertStringContainsString('Manual Complainant', $certificate->rendered_text);
        $this->assertStringContainsString('Manual Respondent', $certificate->rendered_text);
        $this->assertStringNotContainsString('Certificate Complainant', $certificate->rendered_text);
        $this->assertStringContainsString('Republic of the Philippines', $certificate->rendered_text);
        $this->assertStringContainsString('Barangay of Colorado', $certificate->rendered_text);
        $this->assertStringContainsString('KP Form No. 20-A', $certificate->rendered_text);
        $this->assertStringContainsString('Pangkat Secretary', $certificate->rendered_text);
        $this->get(route('cases.certificates.show', [$case, $certificate]))
            ->assertOk()->assertSee('Manual Complainant')->assertSee('Manual Respondent')->assertSee('KP Form No. 20-A');
    }

    public function test_rejected_settlement_uses_the_kp_form_twenty_wording(): void
    {
        $user = $this->authorizedCertificateUser();
        $case = $this->createCaseWithFinalOutcome();
        $case->resolution()->create([
            'settlement_agreement' => 'The parties agreed on a payment plan.',
            'final_resolution' => 'The parties reached an amicable settlement.',
            'settlement_date' => '2026-11-20',
            'successful_settlement' => true,
            'recorded_by' => $user->id,
        ]);

        $this->actingAs($user)->post(route('cases.certificates.review', $case), [
            'eligibility_verified' => '1',
            'certificate_type' => 'repudiated_settlement',
            'basis_details' => 'The settlement was repudiated.',
        ])->assertRedirect();
        $certificate = $case->certificates()->sole();
        $this->actingAs($user)->post(route('cases.certificates.store', $case))
            ->assertRedirect(route('cases.certificates.show', [$case, $certificate]));

        $renderedText = $certificate->fresh()->rendered_text;
        $this->assertStringContainsString('KP Form No. 20', $renderedText);
        $this->assertStringContainsString('A settlement was reached.', $renderedText);
        $this->assertStringContainsString('The settlement has been repudiated in a statement sworn to before the Punong Barangay', $renderedText);
        $this->assertStringContainsString('Lupon Secretary', $renderedText);
    }

    public function test_native_printing_and_local_pdf_export_do_not_issue_the_certificate(): void
    {
        $user = $this->authorizedCertificateUser();
        $case = $this->createCaseWithFinalOutcome();
        $certificate = $this->prepareCertificate($user, $case);
        $pdfContents = "%PDF-1.4\nOffline CFA fixture\n%%EOF";
        $destination = sys_get_temp_dir().DIRECTORY_SEPARATOR.'CFA-'.Str::uuid().'.pdf';
        $printedContents = null;

        config([
            'nativephp.running' => true,
            'nativephp-internal.api_url' => 'http://native.test',
        ]);
        Http::preventStrayRequests();
        Http::fake([
            'http://native.test/system/print-to-pdf' => Http::response([
                'result' => base64_encode($pdfContents),
            ]),
            'http://native.test/system/print-file' => function (ClientRequest $request) use (&$printedContents) {
                $printedContents = file_get_contents($request['path']);

                return Http::response(['result' => true]);
            },
            'http://native.test/dialog/save' => Http::response(['result' => $destination]),
        ]);

        try {
            $this->actingAs($user)
                ->from(route('cases.certificates.show', [$case, $certificate]))
                ->post(route('cases.certificates.print', [$case, $certificate]))
                ->assertRedirect(route('cases.certificates.show', [$case, $certificate]))
                ->assertSessionHas('success', 'Certificate sent to the default printer. Printing does not record issuance.');

            $this->assertSame($pdfContents, $printedContents);

            $this->actingAs($user)
                ->from(route('cases.certificates.show', [$case, $certificate]))
                ->post(route('cases.certificates.pdf', [$case, $certificate]))
                ->assertRedirect(route('cases.certificates.show', [$case, $certificate]))
                ->assertSessionHas('success', 'Certificate PDF saved locally. Saving does not record issuance.');

            $this->assertSame($pdfContents, file_get_contents($destination));
            $this->assertDatabaseHas('case_certificates', [
                'id' => $certificate->id,
                'status' => 'Draft',
                'issued_at' => null,
            ]);
            Http::assertSent(fn (ClientRequest $request): bool => str_ends_with($request->url(), '/dialog/save')
                && $request['defaultPath'] === 'CFA-kp-form-20-a-failed-conciliation-'.preg_replace('/[^A-Za-z0-9_-]/', '-', $case->case_number).'.pdf');
            Http::assertSent(fn (ClientRequest $request): bool => str_ends_with($request->url(), '/system/print-to-pdf')
                && str_contains(base64_decode($request['html']), $case->case_number)
                && ! str_contains(base64_decode($request['html']), 'Save as PDF'));
        } finally {
            if (is_file($destination)) {
                unlink($destination);
            }
        }
    }

    public function test_cancelled_native_pdf_save_does_not_change_certificate_status(): void
    {
        $user = $this->authorizedCertificateUser();
        $case = $this->createCaseWithFinalOutcome();
        $certificate = $this->prepareCertificate($user, $case);

        config([
            'nativephp.running' => true,
            'nativephp-internal.api_url' => 'http://native.test',
        ]);
        Http::preventStrayRequests();
        Http::fake([
            'http://native.test/dialog/save' => Http::response(['result' => null]),
        ]);

        $this->actingAs($user)
            ->from(route('cases.certificates.show', [$case, $certificate]))
            ->post(route('cases.certificates.pdf', [$case, $certificate]))
            ->assertRedirect(route('cases.certificates.show', [$case, $certificate]))
            ->assertSessionHas('info', 'PDF save was cancelled. The certificate was not marked as issued.');

        $this->assertDatabaseHas('case_certificates', [
            'id' => $certificate->id,
            'status' => 'Draft',
            'issued_at' => null,
        ]);
    }

    public function test_native_printer_failure_is_reported_without_issuing_the_certificate(): void
    {
        $user = $this->authorizedCertificateUser();
        $case = $this->createCaseWithFinalOutcome();
        $certificate = $this->prepareCertificate($user, $case);

        config([
            'nativephp.running' => true,
            'nativephp-internal.api_url' => 'http://native.test',
        ]);
        Http::preventStrayRequests();
        Http::fake([
            'http://native.test/system/print-to-pdf' => Http::response([
                'result' => base64_encode("%PDF-1.4\nCFA fixture\n%%EOF"),
            ]),
            'http://native.test/system/print-file' => Http::response([], 500),
        ]);

        $this->actingAs($user)
            ->from(route('cases.certificates.show', [$case, $certificate]))
            ->post(route('cases.certificates.print', [$case, $certificate]))
            ->assertRedirect(route('cases.certificates.show', [$case, $certificate]))
            ->assertSessionHas('error', 'The printer did not accept the certificate. The certificate was not marked as issued.');

        $this->assertDatabaseHas('case_certificates', [
            'id' => $certificate->id,
            'status' => 'Draft',
            'issued_at' => null,
        ]);
    }

    private function prepareCertificate(User $user, CaseModel $case): CaseCertificate
    {
        $this->actingAs($user)->post(route('cases.certificates.review', $case), [
            'eligibility_verified' => '1',
        ])->assertRedirect();
        $certificate = $case->certificates()->sole();

        $this->actingAs($user)->post(route('cases.certificates.store', $case))
            ->assertRedirect(route('cases.certificates.show', [$case, $certificate]));

        return $certificate->refresh();
    }

    private function createCaseWithFinalOutcome(): CaseModel
    {
        $complainant = Resident::create([
            'full_name' => 'Certificate Complainant',
            'address' => 'Test address',
        ]);
        $category = CaseCategory::create(['name' => 'Certificate category']);
        $case = CaseModel::create([
            'case_number' => 'BRJ-2026-0006',
            'title' => 'Certificate test complaint',
            'complainant_id' => $complainant->id,
            'category_id' => $category->id,
            'status' => 'Unresolved',
            'case_outcome' => 'Unresolved',
            'incident_date' => '2026-11-19',
            'complaint_date' => '2026-11-20',
            'incident_location' => 'Barangay hall',
            'complaint_description' => 'Certificate test details.',
        ]);
        $case->outcomes()->create([
            'reason' => 'The parties did not reach an agreement.',
            'outcome_date' => '2026-11-20',
            'recorded_by' => User::factory()->create(['role' => 'Administrator'])->id,
        ]);
        $case->mediationSessions()->create([
            'title' => 'Final conciliation hearing',
            'scheduled_at' => '2026-11-20 10:00:00',
            'status' => 'Under Conciliation',
        ]);

        return $case;
    }

    private function authorizedCertificateUser(): User
    {
        return User::factory()->create([
            'role' => 'Barangay Secretary',
            'status' => 'Active',
            'can_manage_certificates' => true,
        ]);
    }
}
