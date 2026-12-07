<?php

namespace App\Services;

use App\Models\CaseModel;
use App\Models\SystemSetting;

class CfaEligibilityService
{
    /**
     * @return array{eligible_for_review: bool, reason: string, unresolved: bool, final_conciliation_recorded: bool}
     */
    public function review(CaseModel $case): array
    {
        if (! $case->permitsCaseProcessing()) {
            return [
                'eligible_for_review' => false,
                'reason' => 'CFA review requires a complaint eligible for case processing.',
                'unresolved' => false,
                'final_conciliation_recorded' => false,
            ];
        }
        $unresolved = $case->outcomes()->exists()
            || $case->resolution()->where('successful_settlement', false)->exists()
            || $case->case_outcome === 'Unresolved';

        $finalConciliationRecorded = in_array($case->status, [
            'Under Conciliation',
            'For Documentation',
        ], true)
            || $case->mediationSessions()->whereIn('status', ['Under Conciliation', 'For Documentation'])->exists()
            || $case->updates()
                ->where('type', 'status')
                ->where(function ($query): void {
                    $query->where('message', 'like', '%to Under Conciliation.%')
                        ->orWhere('message', 'like', '%to For Documentation.%');
                })
                ->exists();

        if (! $unresolved) {
            return [
                'eligible_for_review' => false,
                'reason' => 'A recorded non-settlement outcome is required before CFA eligibility can be reviewed.',
                'unresolved' => false,
                'final_conciliation_recorded' => $finalConciliationRecorded,
            ];
        }

        if (! $finalConciliationRecorded) {
            return [
                'eligible_for_review' => false,
                'reason' => 'The case record does not show final conciliation proceedings. Continue the applicable conciliation process before reviewing CFA eligibility.',
                'unresolved' => true,
                'final_conciliation_recorded' => false,
            ];
        }

        return [
            'eligible_for_review' => $case->status !== 'Closed' && ! $case->closed_at,
            'reason' => $case->status === 'Closed' || $case->closed_at
                ? 'This case is closed. Certificate activity is view-only.'
                : 'The recorded outcome and final conciliation activity are ready for an authorized eligibility review. This does not itself establish legal eligibility.',
            'unresolved' => true,
            'final_conciliation_recorded' => true,
        ];
    }

    public function hasApprovedTemplate(): bool
    {
        return trim((string) SystemSetting::value('cfa_template', '')) !== ''
            && filter_var(SystemSetting::value('cfa_template_approved', false), FILTER_VALIDATE_BOOLEAN);
    }

    public function draftTemplate(): string
    {
        return implode("\n", [
            'DRAFT TEMPLATE — REQUIRES REVIEW AND APPROVAL',
            'Use the wording approved by the barangay for the applicable ground.',
            '{{barangay_name}}',
            '{{barangay_address}}',
            '',
            'Barangay Case No. {{case_number}}',
            'Subject: {{complaint_title}}',
            'Complainant(s): {{complainant_name}}',
            'Address: {{complainant_address}}',
            'Respondent(s): {{respondent_details}}',
            'Complaint filed: {{complaint_date}}',
            '',
            'Final conciliation record',
            '{{conciliation_details}}',
            '',
            'Outcome date: {{outcome_date}}',
            'Ground for certification: {{grounds_for_certification}}',
            'Date prepared: {{certificate_date}}',
            '',
            'Authorized signatories: {{authorized_signatories}}',
            '',
            '____________________________',
            'Certifying secretary',
            '',
            '____________________________',
            'Attesting chairperson',
        ]);
    }
}
