<?php

namespace App\Services;

use App\Models\CaseModel;
use App\Models\SystemSetting;

class CfaEligibilityService
{
    public const TYPES = [
        'unsuccessful_conciliation' => 'KP Form 20-A — Failed conciliation',
        'repudiated_settlement' => 'KP Form 20 — Settlement repudiated',
        'respondent_nonappearance' => 'KP Form 20-B — Respondent failed to appear before the Pangkat',
    ];

    /**
     * @return array{eligible_for_review: bool, reason: string, unresolved: bool, final_conciliation_recorded: bool}
     */
    public function review(CaseModel $case, string $certificateType = 'unsuccessful_conciliation'): array
    {
        if (! $case->permitsCaseProcessing()) {
            return [
                'eligible_for_review' => false,
                'reason' => 'CFA review requires a complaint eligible for case processing.',
                'unresolved' => false,
                'final_conciliation_recorded' => false,
            ];
        }
        $case->loadMissing(['outcomes', 'resolution', 'mediationSessions', 'updates']);
        $unresolved = $case->outcomes->isNotEmpty()
            || ($case->resolution && ! $case->resolution->successful_settlement && $case->resolution->successful_settlement !== null)
            || $case->case_outcome === 'Unresolved';

        $conciliationStatuses = ['Under Conciliation', 'For Documentation'];
        $finalConciliationRecorded = in_array($case->status, $conciliationStatuses, true)
            || $case->mediationSessions->whereIn('status', $conciliationStatuses)->isNotEmpty()
            || $case->updates->where('type', 'status')->contains(fn ($update): bool => str_contains(strtolower($update->message), 'to under conciliation.')
                || str_contains(strtolower($update->message), 'to for documentation.'));
        $settlementRecorded = $case->resolution?->successful_settlement && $case->resolution->settlement_agreement !== null;
        $respondentNonappearanceRecorded = $case->mediationSessions->where('hearing_type', 'Conciliation')->contains('status', 'No-show');

        $groundAvailable = match ($certificateType) {
            'unsuccessful_conciliation' => $unresolved && $finalConciliationRecorded,
            'repudiated_settlement' => $settlementRecorded,
            'respondent_nonappearance' => $respondentNonappearanceRecorded,
            default => false,
        };

        $groundReason = match ($certificateType) {
            'unsuccessful_conciliation' => ! $unresolved
                ? 'A recorded non-settlement outcome is required for this CFA form.'
                : 'The case record does not show final conciliation proceedings for this CFA form.',
            'repudiated_settlement' => 'A recorded successful settlement is required before this repudiation-based CFA can be reviewed.',
            'respondent_nonappearance' => 'Record a conciliation hearing as No-show before reviewing this CFA form.',
            default => 'Select a supported CFA form.',
        };

        $caseIsClosed = $case->status === 'Closed' || $case->closed_at || $case->archived_at;
        $eligible = $groundAvailable && ! $caseIsClosed;

        return [
            'eligible_for_review' => $eligible,
            'reason' => $caseIsClosed
                ? 'This case is closed or archived. Certificate activity is view-only.'
                : ($eligible
                    ? 'The records support an authorized review of the selected CFA ground. This does not itself establish legal eligibility.'
                    : $groundReason),
            'unresolved' => $unresolved,
            'final_conciliation_recorded' => $finalConciliationRecorded,
        ];
    }

    public function hasApprovedTemplate(): bool
    {
        return filter_var(SystemSetting::value('cfa_forms_approved', false), FILTER_VALIDATE_BOOLEAN);
    }

    public function templateForType(string $certificateType): string
    {
        abort_unless(array_key_exists($certificateType, self::TYPES), 422);

        return trim((string) SystemSetting::value('cfa_template_'.$certificateType, ''))
            ?: $this->draftTemplate($certificateType);
    }

    public function draftTemplate(string $certificateType = 'unsuccessful_conciliation'): string
    {
        $caption = [
            'Republic of the Philippines',
            'Province of {{province}}',
            'CITY OF {{city}}',
            'Barangay of {{barangay_name}}',
            '',
            'OFFICE OF THE LUPONG TAGAPAMAYAPA',
            '',
            'Barangay Case No. {{case_number}}',
            'For: {{complaint_title}}',
            '',
            '{{complainant_name}}',
            'Complainant/s',
            '',
            '- against -',
            '',
            '{{respondent_details}}',
            'Respondent/s',
            '',
            'CERTIFICATION TO FILE ACTION',
            '{{form_number}}',
            '',
        ];

        $body = match ($certificateType) {
            'repudiated_settlement' => [
                'This is to certify that:',
                '',
                '1. There has been a personal confrontation between the parties before the Punong Barangay/Pangkat ng Tagapagkasundo.',
                '',
                '2. A settlement was reached.',
                '',
                '3. The settlement has been repudiated in a statement sworn to before the Punong Barangay by ______________________________ on the ground of ______________________________.',
                '',
                '4. Therefore, the corresponding complaint for the dispute may now be filed in court/government office.',
            ],
            'respondent_nonappearance' => [
                'This is to certify that:',
                '',
                '1. There was a personal confrontation between the parties before the Punong Barangay but mediation failed.',
                '',
                '2. The Punong Barangay set the meeting of the parties for the constitution of the Pangkat.',
                '',
                '3. The respondent/s willfully failed or refused to appear without justifiable reason at the conciliation proceedings before the Pangkat.',
                '',
                '4. Therefore, the corresponding complaint for the dispute may now be filed in court/government office.',
            ],
            default => [
                'This is to certify that:',
                '',
                '1. There has been a personal confrontation between the parties before the Punong Barangay but mediation failed;',
                '',
                '2. The Pangkat ng Tagapagkasundo was constituted but the personal confrontation before the Pangkat likewise did not result into a settlement; and',
                '',
                '3. Therefore, the corresponding complaint for the dispute may now be filed in court/government office.',
            ],
        };

        $signatureTitle = $certificateType === 'repudiated_settlement' ? 'Lupon' : 'Pangkat';

        return implode("\n", [
            ...$caption,
            ...$body,
            '',
            'This {{certificate_day}} day of {{certificate_month}}, {{certificate_year}}.',
            '',
            '____________________________',
            $signatureTitle.' Secretary',
            '',
            'Attested'.($signatureTitle === 'Pangkat' ? ' by' : '').':',
            '',
            '____________________________',
            $signatureTitle.' Chairman',
        ]);
    }
}
