<?php

namespace App\Services;

use App\Models\CaseModel;
use App\Models\CaseUpdate;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

class CaseStatusService
{
    private const TRANSITIONS = [
        'Received' => ['Under Assessment', 'Pending Mediation', 'Scheduled', 'Referred', 'Archived'],
        'Under Assessment' => ['Pending Mediation', 'Scheduled', 'Referred', 'Archived'],
        'Pending Mediation' => ['Under Mediation', 'Scheduled', 'Referred', 'Archived'],
        'Scheduled' => ['Under Assessment', 'Pending Mediation', 'Under Mediation', 'Referred', 'Archived'],
        'Under Mediation' => ['For Pangkat Constitution', 'Settled', 'Referred', 'Archived'],
        'For Pangkat Constitution' => ['Pending Conciliation', 'Referred', 'Archived'],
        'Pending Conciliation' => ['Under Conciliation', 'Referred', 'Archived'],
        'Under Conciliation' => ['For Documentation', 'Settled', 'Arbitration', 'Unresolved', 'Referred', 'Archived'],
        'For Documentation' => ['Settled', 'Arbitration', 'Unresolved', 'Referred', 'Archived'],
        'Settled' => ['Closed', 'Archived'],
        'Arbitration' => ['Archived'],
        'Unresolved' => ['Pending Conciliation', 'Referred', 'Closed', 'Archived'],
        'Referred' => ['Closed', 'Archived'],
        'Archived' => [],
        'Closed' => [],
    ];

    public function transition(CaseModel $case, string $status, ?string $notes = null): void
    {
        if (! $this->canTransition($case, $status)) {
            throw new InvalidArgumentException("Cannot change case status from {$case->status} to {$status}.");
        }

        $previousStatus = $case->status;
        $case->status = $status;
        if ($status === 'Unresolved') {
            $case->case_outcome = 'Unresolved';
        }
        if ($status === 'Settled') {
            $case->case_outcome = 'Settled';
        }
        if ($status === 'Archived') {
            $case->archived_at = now();
        }
        $case->save();

        CaseUpdate::create([
            'case_id' => $case->id,
            'user_id' => Auth::id(),
            'type' => 'status',
            'message' => 'Case status changed from '.$previousStatus.' to '.$status.'.'.($notes ? ' '.$notes : ''),
        ]);
    }

    public function canTransition(CaseModel $case, string $status): bool
    {
        return $case->permitsCaseProcessing() && ! $this->isClosed($case)
            && in_array($status, self::TRANSITIONS[$case->status] ?? [], true);
    }

    public function isClosed(CaseModel $case): bool
    {
        return $case->closed_at !== null || $case->status === 'Closed';
    }

    public function assertOpen(CaseModel $case): void
    {
        if (! $case->permitsCaseProcessing()) {
            throw ValidationException::withMessages(['case' => $case->isRejected()
                ? 'Rejected complaints cannot proceed through KP processing.'
                : CaseModel::AWAITING_APPROVAL_MESSAGE]);
        }
        if ($this->isClosed($case)) {
            throw ValidationException::withMessages([
                'case' => 'This case is already closed and can only be viewed.',
            ]);
        }
    }

    public function canScheduleHearing(CaseModel $case): bool
    {
        if (! $case->permitsCaseProcessing() || $this->isClosed($case)) {
            return false;
        }

        if ($case->status === 'Unresolved') {
            return ! $this->hasFinalConciliationActivity($case);
        }

        return in_array($case->status, [
            'Received',
            'Under Assessment',
            'Pending Mediation',
            'Scheduled',
            'Under Mediation',
            'For Pangkat Constitution',
            'Pending Conciliation',
            'Under Conciliation',
        ], true);
    }

    public function shouldTransitionToScheduled(CaseModel $case): bool
    {
        return in_array($case->status, [
            'Received',
            'Under Assessment',
            'Pending Mediation',
        ], true);
    }

    public function shouldTransitionToPendingConciliation(CaseModel $case): bool
    {
        return $case->status === 'For Pangkat Constitution'
            || ($case->status === 'Unresolved' && $this->canScheduleHearing($case));
    }

    public function canRecordResolution(CaseModel $case, bool $successfulSettlement): bool
    {
        if (! $case->permitsCaseProcessing() || $this->isClosed($case)) {
            return false;
        }

        if ($successfulSettlement) {
            return $case->status === 'Settled'
                || $this->canTransition($case, 'Settled');
        }

        if ($case->status === 'Unresolved') {
            return $this->hasFinalConciliationActivity($case)
                && $this->hasUnresolvedOutcome($case);
        }

        if ($case->status === 'Referred') {
            return $this->hasFinalConciliationActivity($case)
                && $this->hasUnresolvedOutcome($case);
        }

        return $this->canTransition($case, 'Unresolved')
            && in_array($case->status, ['Under Conciliation', 'For Documentation'], true);
    }

    public function isEligibleForResolution(CaseModel $case): bool
    {
        return $this->canRecordResolution($case, true)
            || $this->canRecordResolution($case, false);
    }

    public function hearingIneligibilityMessage(CaseModel $case): string
    {
        if ($this->isClosed($case)) {
            return 'Closed cases cannot receive new hearing schedules.';
        }

        if ($case->status === 'Unresolved' && $this->hasFinalConciliationActivity($case)) {
            return 'A new conciliation hearing cannot be scheduled after final conciliation has been recorded.';
        }

        return "Cases with status {$case->status} cannot receive new hearing schedules.";
    }

    public function resolutionIneligibilityMessage(CaseModel $case, bool $successfulSettlement): string
    {
        if ($this->isClosed($case)) {
            return 'Closed cases cannot receive resolution updates.';
        }

        if (! $successfulSettlement
            && $case->status === 'Unresolved'
            && ! $this->hasFinalConciliationActivity($case)) {
            return 'Record the applicable final conciliation proceedings before recording a non-settlement outcome.';
        }

        $outcome = $successfulSettlement ? 'settlement' : 'non-settlement';

        return "A {$outcome} outcome cannot be recorded while this case is {$case->status}.";
    }

    public function hasFinalConciliationActivity(CaseModel $case): bool
    {
        return $case->mediationSessions()
            ->whereIn('status', ['Under Conciliation', 'For Documentation'])
            ->exists()
            || $case->updates()
                ->where('type', 'status')
                ->where(function ($query): void {
                    $query->where('message', 'like', '%to Under Conciliation.%')
                        ->orWhere('message', 'like', '%to For Documentation.%');
                })
                ->exists();
    }

    private function hasUnresolvedOutcome(CaseModel $case): bool
    {
        return $case->case_outcome === 'Unresolved'
            || $case->outcomes()->exists()
            || $case->resolution()->where('successful_settlement', false)->exists();
    }
}
