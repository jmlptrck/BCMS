<?php

namespace App\Http\Controllers;

use App\Models\CaseCertificate;
use App\Models\CaseModel;
use App\Models\CaseUpdate;
use App\Models\SystemSetting;
use App\Services\CfaEligibilityService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Native\Desktop\Dialog;
use Native\Desktop\Facades\System;
use RuntimeException;
use Throwable;

class CaseCertificateController extends Controller
{
    private const PAPER_SIZES = ['A4', 'Letter', 'Legal'];

    public function review(Request $request, CaseModel $case, CfaEligibilityService $eligibilityService)
    {
        $this->authorizeCertificateAccess();

        if ($case->closed_at || $case->status === 'Closed') {
            return redirect()->route('cases.show', $case)->with('error', 'Closed cases cannot receive certificate activity.');
        }

        $certificateType = $request->input('certificate_type', 'unsuccessful_conciliation');
        $data = $request->validate([
            'eligibility_verified' => ['required', 'accepted'],
            'certificate_type' => ['sometimes', 'required', Rule::in(array_keys(CfaEligibilityService::TYPES))],
            'basis_details' => [Rule::requiredIf($certificateType !== 'unsuccessful_conciliation'), 'nullable', 'string', 'max:5000'],
        ]);

        $eligibility = $eligibilityService->review($case, $certificateType);
        if (! $eligibility['eligible_for_review']) {
            throw ValidationException::withMessages([
                'eligibility_verified' => $eligibility['reason'],
            ]);
        }

        $certificate = DB::transaction(function () use ($case, $certificateType, $data): CaseCertificate {
            $case = CaseModel::query()->lockForUpdate()->findOrFail($case->id);
            if ($case->closed_at || $case->status === 'Closed') {
                throw ValidationException::withMessages(['certificate' => 'This case is already closed and can only be viewed.']);
            }
            $existingReview = $case->certificates()
                ->whereIn('status', ['Eligibility Reviewed', 'Draft', 'Approved'])
                ->latest('id')
                ->first();

            if ($existingReview) {
                return $existingReview;
            }

            $certificate = $case->certificates()->create([
                'template_snapshot' => json_encode([
                    'certificate_type' => $certificateType,
                    'basis_details' => trim((string) ($data['basis_details'] ?? '')),
                ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                'rendered_text' => '',
                'status' => 'Eligibility Reviewed',
                'eligibility_verified' => true,
                'eligibility_verified_by' => Auth::id(),
                'eligibility_verified_at' => now(),
            ]);

            CaseUpdate::create([
                'case_id' => $case->id,
                'user_id' => Auth::id(),
                'type' => 'certificate',
                'message' => 'CFA eligibility reviewed by authorized personnel. This review is not an approval or issuance.',
            ]);

            return $certificate;
        });

        $destination = $case->permitsCaseProcessing() || in_array($certificate->status, ['Draft', 'Approved'], true)
            ? route('cases.certificates.show', [$case, $certificate])
            : route('cases.show', $case);

        return redirect($destination)
            ->with('success', $certificate->status === 'Eligibility Reviewed'
                ? 'CFA eligibility review recorded. This does not itself establish legal eligibility.'
                : 'An existing CFA workflow is already recorded.');
    }

    public function store(Request $request, CaseModel $case, CfaEligibilityService $eligibilityService)
    {
        $this->authorizeCertificateAccess();

        if ($case->closed_at || $case->status === 'Closed') {
            return redirect()->route('cases.show', $case)->with('error', 'Closed cases cannot receive certificate activity.');
        }

        $certificate = DB::transaction(function () use ($case, $eligibilityService, $request): CaseCertificate {
            $case = CaseModel::query()->lockForUpdate()->findOrFail($case->id);
            if ($case->closed_at || $case->status === 'Closed') {
                throw ValidationException::withMessages(['certificate' => 'This case is already closed and can only be viewed.']);
            }
            $review = $case->certificates()
                ->whereIn('status', ['Eligibility Reviewed', 'Draft'])
                ->where('eligibility_verified', true)
                ->latest('id')
                ->first();

            if (! $review) {
                throw ValidationException::withMessages([
                    'certificate' => 'Review and record CFA eligibility before preparing a draft.',
                ]);
            }

            $reviewSnapshot = $this->snapshot($review);
            $isRefreshingDraft = $review->status === 'Draft';
            $certificateType = $reviewSnapshot['certificate_type'] ?? 'unsuccessful_conciliation';
            $basisDetails = trim((string) ($reviewSnapshot['basis_details'] ?? ''));

            if (! array_key_exists($certificateType, CfaEligibilityService::TYPES)) {
                throw ValidationException::withMessages([
                    'certificate' => 'Select a supported CFA form and review its requirements again.',
                ]);
            }

            if ($review->status === 'Draft' && ! $request->boolean('refresh_draft')) {
                return $review;
            }

            $approvedCertificate = $case->certificates()
                ->where('status', 'Approved')
                ->latest('id')
                ->first();
            if ($approvedCertificate) {
                return $approvedCertificate;
            }

            $eligibility = $eligibilityService->review($case, $certificateType);
            if (! $eligibility['eligible_for_review']) {
                throw ValidationException::withMessages([
                    'certificate' => $eligibility['reason'],
                ]);
            }

            $template = $eligibilityService->templateForType($certificateType);
            $templateApproved = $eligibilityService->hasApprovedTemplate();
            $paperSize = SystemSetting::value('cfa_paper_size', 'A4');
            $paperSize = in_array($paperSize, self::PAPER_SIZES, true) ? $paperSize : 'A4';
            $signatories = trim((string) SystemSetting::value('cfa_authorized_signatories', ''));
            $outcome = $case->outcomes()->latest('outcome_date')->first();
            $case->loadMissing(['complainant', 'respondents', 'resolution']);
            $legacyOutcome = $case->resolution?->successful_settlement === false ? $case->resolution : null;
            $nonSettlementReason = $outcome?->reason ?? $legacyOutcome?->unresolved_reason;
            $recordedProceedings = $case->mediationSessions()
                ->whereIn('status', ['Under Conciliation', 'For Documentation', 'No-show'])
                ->orderBy('scheduled_at')
                ->get()
                ->map(fn ($session): string => implode(' — ', array_filter([
                    $session->scheduled_at?->format('F j, Y g:i A'),
                    $session->title,
                    $session->status,
                    $session->notes,
                ])))
                ->implode("\n");
            if ($certificateType === 'repudiated_settlement') {
                $settlementDetails = implode("\n", array_filter([
                    $case->resolution?->settlement_date
                        ? 'Settlement date: '.$case->resolution->settlement_date->format('F j, Y')
                        : null,
                    filled($case->resolution?->settlement_agreement) ? 'Recorded agreement: '.$case->resolution->settlement_agreement : null,
                ]));
                $conciliationDetails = implode("\n", array_filter([$settlementDetails, $recordedProceedings]));
            } else {
                $conciliationDetails = $recordedProceedings;
            }
            $ground = CfaEligibilityService::TYPES[$certificateType] ?? CfaEligibilityService::TYPES['unsuccessful_conciliation'];
            $groundDetails = $basisDetails ?: $nonSettlementReason;
            if (filled($groundDetails)) {
                $ground .= "\n".$groundDetails;
            } elseif ($certificateType === 'unsuccessful_conciliation') {
                $ground .= "\nNot recorded; authorized personnel must verify the applicable ground.";
            }
            $case->loadMissing('parties');
            $activeParties = $case->parties->where('active', true);
            $complainantNames = $activeParties->where('role', 'complainant')->pluck('full_name')->filter()->implode("\n");
            $complainantNames = $complainantNames ?: ($case->complainant_display_name ?? 'Not recorded');
            $respondentDetails = $activeParties->where('role', 'respondent')->map(fn ($party) => trim($party->full_name.($party->address ? ' — '.$party->address : '')))->implode("\n");
            $respondentDetails = $respondentDetails ?: ($case->respondent_name ?: $case->respondents
                ->map(fn ($respondent): string => trim($respondent->full_name.($respondent->address ? ' — '.$respondent->address : '')))
                ->implode("\n"));
            $barangayName = trim((string) SystemSetting::value('document_barangay_name', 'Colorado'));
            $barangayName = preg_replace('/^Barangay(?:\\s+of)?\\s+/i', '', $barangayName) ?: $barangayName;
            $certificateDate = now();
            $replacements = [
                '{{barangay_name}}' => $barangayName,
                '{{province}}' => (string) SystemSetting::value('document_province', 'Davao del Sur'),
                '{{city}}' => mb_strtoupper((string) SystemSetting::value('document_city', 'Digos')),
                '{{barangay_address}}' => (string) SystemSetting::value('barangay_address', ''),
                '{{barangay_contact}}' => (string) SystemSetting::value('barangay_contact', ''),
                '{{case_number}}' => $case->case_number,
                '{{certificate_type}}' => CfaEligibilityService::TYPES[$certificateType] ?? CfaEligibilityService::TYPES['unsuccessful_conciliation'],
                '{{form_number}}' => match ($certificateType) {
                    'repudiated_settlement' => 'KP Form No. 20',
                    'respondent_nonappearance' => 'KP Form No. 20-B',
                    default => 'KP Form No. 20-A',
                },
                '{{complaint_title}}' => $case->title,
                '{{complainant_name}}' => $complainantNames,
                '{{complainant_address}}' => $activeParties->where('role', 'complainant')->pluck('address')->filter()->implode('; ') ?: ($case->complainant?->address ?? 'Not recorded'),
                '{{respondents}}' => $case->respondent_display_name ?: 'Not recorded',
                '{{respondent_details}}' => $respondentDetails ?: 'Not recorded',
                '{{complaint_date}}' => $case->complaint_date?->format('F j, Y') ?? 'Not recorded',
                '{{incident_date}}' => $case->incident_date?->format('F j, Y') ?? 'Not recorded',
                '{{incident_location}}' => $case->incident_location ?: 'Not recorded',
                '{{complaint_description}}' => $case->complaint_description ?: 'Not recorded',
                '{{conciliation_details}}' => $conciliationDetails ?: 'No related proceeding details are recorded.',
                '{{grounds_for_certification}}' => $ground,
                '{{outcome_date}}' => ($outcome?->outcome_date ?? $case->resolution?->settlement_date ?? $legacyOutcome?->settlement_date)?->format('F j, Y') ?? 'Not recorded',
                '{{unresolved_reason}}' => $nonSettlementReason ?? 'Not recorded',
                '{{certificate_date}}' => $certificateDate->format('F j, Y'),
                '{{certificate_day}}' => $certificateDate->format('j'),
                '{{certificate_month}}' => $certificateDate->format('F'),
                '{{certificate_year}}' => $certificateDate->format('Y'),
                '{{authorized_signatories}}' => $signatories ?: 'Not configured; review required.',
            ];
            $snapshot = json_encode([
                'certificate_type' => $certificateType,
                'basis_details' => $basisDetails,
                'form_number' => match ($certificateType) {
                    'repudiated_settlement' => 'KP Form 20',
                    'respondent_nonappearance' => 'KP Form 20-B',
                    default => 'KP Form 20-A',
                },
                'template' => $template,
                'template_approved' => $templateApproved,
                'template_fingerprint' => hash('sha256', trim($template)),
                'paper_size' => $paperSize,
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
            $renderedText = strtr($template, $replacements);

            $review->update([
                'template_snapshot' => $snapshot,
                'rendered_text' => $renderedText,
                'status' => 'Draft',
                'prepared_by' => Auth::id(),
                'prepared_at' => now(),
            ]);

            CaseUpdate::create([
                'case_id' => $case->id,
                'user_id' => Auth::id(),
                'type' => 'certificate',
                'message' => $isRefreshingDraft
                    ? 'CFA draft refreshed from the current form template and case information. The draft is not approved or issued.'
                    : 'CFA draft prepared from the recorded case information. The draft is not approved or issued.',
            ]);

            return $review;
        });

        $message = $certificate->status === 'Draft'
            ? ($request->boolean('refresh_draft')
                ? 'CFA draft refreshed from the current form template. Review it before approval or printing.'
                : 'CFA draft prepared for review. It has not been approved or issued.')
            : 'An existing CFA record was opened; no duplicate certificate was created.';

        return redirect()->route('cases.certificates.show', [$case, $certificate])
            ->with('success', $message);
    }

    public function show(CaseModel $case, CaseCertificate $certificate, CfaEligibilityService $eligibilityService)
    {
        $caseCertificate = $certificate->load([
            'eligibilityVerifier',
            'preparer',
            'approver',
            'issuer',
        ]);
        $snapshot = $this->snapshot($caseCertificate);
        $certificateTypeKey = $snapshot['certificate_type'] ?? 'unsuccessful_conciliation';
        $paperSize = in_array($snapshot['paper_size'] ?? null, self::PAPER_SIZES, true)
            ? $snapshot['paper_size']
            : 'A4';
        $templateApproved = (bool) ($snapshot['template_approved'] ?? false);
        $certificateType = CfaEligibilityService::TYPES[$snapshot['certificate_type'] ?? 'unsuccessful_conciliation']
            ?? CfaEligibilityService::TYPES['unsuccessful_conciliation'];
        $basisDetails = (string) ($snapshot['basis_details'] ?? '');
        $currentTemplate = $eligibilityService->templateForType($certificateTypeKey);
        $approvalAvailable = $eligibilityService->hasApprovedTemplate()
            && hash_equals((string) ($snapshot['template_fingerprint'] ?? ''), hash('sha256', $currentTemplate));
        $formNumber = $snapshot['form_number'] ?? 'KP Form No. 20-A';
        $canPrepare = $caseCertificate->status === 'Eligibility Reviewed' && ! $case->archived_at
            && Auth::user()?->canManageCertificates()
            && $eligibilityService->review($case, $certificateTypeKey)['eligible_for_review'];

        return view('cases.certificates.show', compact(
            'case',
            'caseCertificate',
            'paperSize',
            'formNumber',
            'certificateType',
            'basisDetails',
            'templateApproved',
            'approvalAvailable',
            'canPrepare',
        ));
    }

    public function update(Request $request, CaseModel $case, CaseCertificate $certificate)
    {
        $this->authorizeCertificateAccess();

        if ($case->closed_at || $case->status === 'Closed' || $certificate->status !== 'Draft') {
            return back()->with('error', 'Only an open case CFA draft can be edited.');
        }

        $validated = $request->validate([
            'rendered_text' => ['required', 'string', 'max:30000'],
        ]);

        DB::transaction(function () use ($case, $certificate, $validated): void {
            $case = CaseModel::query()->lockForUpdate()->findOrFail($case->id);
            if ($case->closed_at || $case->status === 'Closed') {
                throw ValidationException::withMessages(['rendered_text' => 'This case is already closed and can only be viewed.']);
            }
            $draft = $case->certificates()
                ->lockForUpdate()
                ->findOrFail($certificate->id);
            if ($draft->status !== 'Draft') {
                throw ValidationException::withMessages([
                    'rendered_text' => 'Only a draft certificate can be edited.',
                ]);
            }

            if ($draft->rendered_text === $validated['rendered_text']) {
                return;
            }

            $draft->update(['rendered_text' => $validated['rendered_text']]);
            CaseUpdate::create([
                'case_id' => $case->id,
                'user_id' => Auth::id(),
                'type' => 'certificate',
                'message' => 'CFA draft content edited.',
            ]);
        });

        return back()->with('success', 'CFA draft updated.');
    }

    public function approve(CaseModel $case, CaseCertificate $certificate, CfaEligibilityService $eligibilityService)
    {
        $this->authorizeCertificateAccess();
        if ($case->closed_at || $case->status === 'Closed') {
            return redirect()->route('cases.show', $case)->with('error', 'Closed cases cannot have certificate activity changed.');
        }

        $snapshot = $this->snapshot($certificate);
        $certificateType = $snapshot['certificate_type'] ?? 'unsuccessful_conciliation';
        $currentTemplate = $eligibilityService->templateForType($certificateType);
        if (! $eligibilityService->hasApprovedTemplate()
            || ! ($snapshot['template_approved'] ?? false)
            || ! hash_equals((string) ($snapshot['template_fingerprint'] ?? ''), hash('sha256', $currentTemplate))) {
            throw ValidationException::withMessages([
                'certificate' => 'Approval requires the selected KP form to remain explicitly approved in Settings. Review eligibility and prepare a new draft if its wording has changed.',
            ]);
        }

        DB::transaction(function () use ($case, $certificate): void {
            $case = CaseModel::query()->lockForUpdate()->findOrFail($case->id);
            if ($case->closed_at || $case->status === 'Closed') {
                throw ValidationException::withMessages(['certificate' => 'This case is already closed and can only be viewed.']);
            }
            $certificate = $case->certificates()->lockForUpdate()->findOrFail($certificate->id);
            if ($certificate->status !== 'Draft'
                || ! $certificate->eligibility_verified
                || ! $certificate->eligibility_verified_at
                || trim((string) $certificate->rendered_text) === '') {
                throw ValidationException::withMessages([
                    'certificate' => 'Only a prepared draft with recorded eligibility verification can be approved.',
                ]);
            }

            $certificate->update([
                'status' => 'Approved',
                'approved_by' => Auth::id(),
                'approved_at' => now(),
            ]);

            CaseUpdate::create([
                'case_id' => $case->id,
                'user_id' => Auth::id(),
                'type' => 'certificate',
                'message' => 'CFA draft explicitly approved.',
            ]);
        });

        return back()->with('success', 'CFA draft approved. It has not been issued.');
    }

    public function issue(CaseModel $case, CaseCertificate $certificate)
    {
        $this->authorizeCertificateAccess();
        if ($case->closed_at || $case->status === 'Closed') {
            return redirect()->route('cases.show', $case)->with('error', 'Closed cases cannot have certificate activity changed.');
        }

        DB::transaction(function () use ($case, $certificate): void {
            $case = CaseModel::query()->lockForUpdate()->findOrFail($case->id);
            if ($case->closed_at || $case->status === 'Closed') {
                throw ValidationException::withMessages(['certificate' => 'This case is already closed and can only be viewed.']);
            }
            $certificate = $case->certificates()->lockForUpdate()->findOrFail($certificate->id);
            if ($certificate->status !== 'Approved') {
                throw ValidationException::withMessages([
                    'certificate' => 'Only an explicitly approved certificate can be issued.',
                ]);
            }

            $certificate->update([
                'status' => 'Issued',
                'issued_by' => Auth::id(),
                'issued_at' => now(),
            ]);

            CaseUpdate::create([
                'case_id' => $case->id,
                'user_id' => Auth::id(),
                'type' => 'certificate',
                'message' => 'CFA explicitly issued.',
            ]);
        });

        return ($case->permitsCaseProcessing() ? redirect()->route('cases.open', $case) : back())
            ->with('success', 'CFA issued and recorded.');
    }

    public function print(CaseModel $case, CaseCertificate $certificate)
    {
        $this->authorizeCertificateAccess();
        $this->assertPrintable($certificate);

        if (! $this->nativeDesktopIsRunning()) {
            return back()->with('error', 'Direct printing is available only in the NativePHP desktop app. You can save the PDF and print it locally.');
        }

        $temporaryPath = storage_path('app/cfa-print-'.Str::uuid().'.pdf');

        try {
            $this->writePdf($temporaryPath, $case, $certificate);
            if (! System::printFile($temporaryPath)) {
                return back()->with('error', 'The printer did not accept the certificate. The certificate was not marked as issued.');
            }
        } catch (Throwable $exception) {
            Log::error('Native CFA printing failed.', ['exception' => $exception::class]);

            return back()->with('error', 'The certificate could not be sent to the printer. Check the local printer and try again.');
        } finally {
            if (is_file($temporaryPath) && ! unlink($temporaryPath)) {
                Log::warning('A temporary CFA print file could not be removed.');
            }
        }

        return back()->with('success', 'Certificate sent to the default printer. Printing does not record issuance.');
    }

    public function savePdf(CaseModel $case, CaseCertificate $certificate)
    {
        $this->authorizeCertificateAccess();
        $this->assertPrintable($certificate);

        if (! $this->nativeDesktopIsRunning()) {
            return back()->with('error', 'The local save dialog is available only in the NativePHP desktop app.');
        }

        $temporaryPath = null;

        try {
            $certificateType = $this->snapshot($certificate)['certificate_type'] ?? 'unsuccessful_conciliation';
            $typeSlug = Str::slug(CfaEligibilityService::TYPES[$certificateType] ?? CfaEligibilityService::TYPES['unsuccessful_conciliation']);
            $filename = 'CFA-'.$typeSlug.'-'.preg_replace('/[^A-Za-z0-9._-]/', '-', $case->case_number).'.pdf';
            $destination = Dialog::new()
                ->title('Save Certificate to File Action as PDF')
                ->defaultPath($filename)
                ->filter('PDF documents', ['pdf'])
                ->save();

            if (! is_string($destination) || $destination === '') {
                return back()->with('info', 'PDF save was cancelled. The certificate was not marked as issued.');
            }

            $pdf = $this->pdfContents($case, $certificate);
            $temporaryPath = @tempnam(dirname($destination), '.cfa-');
            if ($temporaryPath === false) {
                throw new RuntimeException('A temporary file could not be created beside the selected destination.');
            }

            $handle = @fopen($temporaryPath, 'wb');
            if ($handle === false) {
                throw new RuntimeException('The temporary PDF file could not be opened.');
            }

            try {
                $offset = 0;
                $length = strlen($pdf);
                while ($offset < $length) {
                    $written = fwrite($handle, substr($pdf, $offset));
                    if ($written === false || $written === 0) {
                        throw new RuntimeException('The PDF could not be fully written to the selected destination.');
                    }

                    $offset += $written;
                }

                if (! fflush($handle)) {
                    throw new RuntimeException('The PDF could not be flushed to the selected destination.');
                }
            } finally {
                fclose($handle);
            }

            if (! @rename($temporaryPath, $destination)) {
                throw new RuntimeException('The PDF could not be moved to the selected destination.');
            }
            $temporaryPath = null;
        } catch (Throwable $exception) {
            Log::error('Native CFA PDF export failed.', ['exception' => $exception::class]);

            return back()->with('error', 'The PDF could not be saved to the selected location. Check local storage access and try again.');
        } finally {
            if (is_string($temporaryPath) && is_file($temporaryPath) && ! unlink($temporaryPath)) {
                Log::warning('A temporary CFA export file could not be removed.');
            }
        }

        return back()->with('success', 'Certificate PDF saved locally. Saving does not record issuance.');
    }

    private function pdfContents(CaseModel $case, CaseCertificate $certificate): string
    {
        $snapshot = $this->snapshot($certificate);
        $paperSize = in_array($snapshot['paper_size'] ?? null, self::PAPER_SIZES, true)
            ? $snapshot['paper_size']
            : 'A4';
        $html = view('cases.certificates.document', [
            'case' => $case,
            'caseCertificate' => $certificate,
            'paperSize' => $paperSize,
            'templateApproved' => (bool) ($snapshot['template_approved'] ?? false),
        ])->render();
        $encodedPdf = System::printToPDF($html, [
            'pageSize' => $paperSize,
            'printBackground' => true,
            'preferCSSPageSize' => true,
        ]);
        $pdf = base64_decode($encodedPdf, true);

        if ($pdf === false || ! str_starts_with($pdf, '%PDF-')) {
            throw new RuntimeException('NativePHP did not return valid PDF data.');
        }

        return $pdf;
    }

    private function writePdf(string $path, CaseModel $case, CaseCertificate $certificate): void
    {
        $pdf = $this->pdfContents($case, $certificate);
        if (file_put_contents($path, $pdf, LOCK_EX) === false) {
            throw new RuntimeException('The temporary PDF could not be written.');
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function snapshot(CaseCertificate $certificate): array
    {
        $snapshot = json_decode((string) $certificate->template_snapshot, true);

        return is_array($snapshot) ? $snapshot : [];
    }

    private function nativeDesktopIsRunning(): bool
    {
        return (bool) config('nativephp.running', false);
    }

    private function assertPrintable(CaseCertificate $certificate): void
    {
        if (! in_array($certificate->status, ['Draft', 'Approved', 'Issued'], true)
            || trim((string) $certificate->rendered_text) === '') {
            throw ValidationException::withMessages([
                'certificate' => 'Prepare the certificate content before previewing, printing, or saving it as a PDF.',
            ]);
        }
    }

    private function authorizeCertificateAccess(): void
    {
        abort_unless(Auth::user()?->canManageCertificates(), 403);
    }
}
