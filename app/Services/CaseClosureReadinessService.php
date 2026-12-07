<?php

namespace App\Services;

use App\Models\CaseModel;

class CaseClosureReadinessService
{
    public function __construct(private CfaEligibilityService $cfaEligibilityService) {}

    /**
     * @return array{eligible: bool, reasons: list<string>}
     */
    public function review(CaseModel $case): array
    {
        $reasons = [];

        if ($case->closed_at || $case->status === 'Closed') {
            $reasons[] = 'This case is already closed.';

            return ['eligible' => false, 'reasons' => $reasons];
        }

        if (! in_array($case->status, ['Settled', 'Unresolved', 'Referred'], true)) {
            $reasons[] = 'A recorded eligible outcome is required before closure.';
        }

        $hasSettlement = $case->resolution()->where('successful_settlement', true)->exists()
            || $case->case_outcome === 'Settled';
        $hasUnresolvedOutcome = $case->outcomes()->exists()
            || $case->resolution()->where('successful_settlement', false)->exists()
            || $case->case_outcome === 'Unresolved';

        if ($case->status === 'Settled' && ! $hasSettlement) {
            $reasons[] = 'Record the settlement outcome before closing this case.';
        }

        if (in_array($case->status, ['Unresolved', 'Referred'], true) && ! $hasUnresolvedOutcome) {
            $reasons[] = 'Record the non-settlement outcome before closing this case.';
        }

        if (in_array($case->status, ['Unresolved', 'Referred'], true)
            && ! $this->cfaEligibilityService->review($case)['final_conciliation_recorded']) {
            $reasons[] = 'Record the applicable final conciliation proceedings before closing an unresolved case.';
        }

        if ($case->referrals()->where('status', 'Pending')->exists()) {
            $reasons[] = 'Complete or otherwise resolve each pending referral before closing this case.';
        }

        if ($case->certificates()->whereIn('status', ['Draft', 'Approved'])->exists()) {
            $reasons[] = 'Complete the prepared certificate workflow before closing this case, or review the draft if it is not applicable.';
        }

        return [
            'eligible' => $reasons === [],
            'reasons' => $reasons,
        ];
    }
}
