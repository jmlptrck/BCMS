<?php

namespace App\Services;

use App\Models\CaseModel;
use App\Models\CaseUpdate;
use App\Models\SystemSetting;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ComplaintApproval
{
    public const REGISTERED = 'registered';

    public const CHECKLIST = [
        'residence' => ['Actual residence', 'Check where each party actually lives. For different cities or municipalities, check whether their barangays adjoin and the parties agree to the appropriate lupon.'],
        'dispute' => ['Nature of the dispute', 'Check who the parties are and what they seek. Review government involvement, disputes about a public officer’s official duties, and offenses with no private offended party.'],
        'jurisdiction' => ['Lupon authority', 'For offenses, verify the applicable penalty and the limits in Section 408. For real property in different cities or municipalities, review the agreement exception.'],
        'venue' => ['Proper venue', 'Review the parties’ barangays, the respondent’s barangay where applicable, and the special rules for real property, workplaces, and schools.'],
        'exclusions' => ['Exclusions and urgent remedies', 'Review any applicable special-law exclusion, including violence against women and children. Check whether an urgent remedy or another exception under Section 412 applies.'],
    ];

    public function recordRegistration(CaseModel $case, User $registrar): void
    {
        if ($registrar->canAutoAcceptRegisteredCases()) {
            $this->recordDecision($case, $registrar, ['decision' => 'accept'], acceptedOnRegistration: true);

            return;
        }

        $recipients = User::query()->where('role', 'Barangay Captain')->where('status', 'Active')->pluck('id');
        foreach ($recipients as $userId) {
            $this->notify($case, $userId, self::REGISTERED);
        }
    }

    public function syncPendingNotifications(User $captain): void
    {
        if (! $captain->canAuthenticateCases()) {
            return;
        }

        CaseModel::query()
            ->where('approval_status', CaseModel::PENDING_APPROVAL)
            ->whereNotExists(function ($query) use ($captain): void {
                $query->from('case_notifications')
                    ->whereColumn('case_notifications.case_id', 'cases.id')
                    ->where('user_id', $captain->id)
                    ->where('event', self::REGISTERED);
            })
            ->select(['id', 'created_at'])
            ->eachById(fn (CaseModel $case) => $this->notify($case, $captain->id, self::REGISTERED));
    }

    public function markViewed(CaseModel $case, User $user): void
    {
        if ($case->isAwaitingApproval() && $user->canAuthenticateCases()) {
            DB::table('case_review_views')->insertOrIgnore([
                'case_id' => $case->id, 'user_id' => $user->id, 'viewed_at' => now(),
            ]);
        }
    }

    /** @param array{decision: string, remarks?: string|null, rejection_reason?: string|null, recommended_action?: string|null} $review */
    public function decide(CaseModel $case, User $captain, array $review): void
    {
        $this->recordDecision($case, $captain, $review);
    }

    /** @param array{decision: string, remarks?: string|null, rejection_reason?: string|null, recommended_action?: string|null} $review */
    private function recordDecision(CaseModel $case, User $reviewer, array $review, bool $acceptedOnRegistration = false): void
    {
        $accepted = $review['decision'] === 'accept';
        $event = $accepted ? CaseUpdate::COMPLAINT_ACCEPTED : CaseUpdate::COMPLAINT_REJECTED;
        DB::transaction(function () use ($case, $reviewer, $review, $accepted, $event, $acceptedOnRegistration): void {
            $case = CaseModel::query()->lockForUpdate()->findOrFail($case->id);
            $reviewerTitle = $reviewer->hasRole('Administrator') ? 'Barangay Administrator' : 'Barangay Captain';
            $remarks = $acceptedOnRegistration ? 'Accepted at registration by the '.$reviewerTitle.'.' : ($review['remarks'] ?? null);
            $changed = CaseModel::query()->whereKey($case->id)
                ->where('approval_status', CaseModel::PENDING_APPROVAL)
                ->whereNull('closed_at')->whereNull('archived_at')->where('status', 'Received')
                ->update([
                    'approval_status' => $accepted ? CaseModel::ACCEPTED : CaseModel::REJECTED,
                    'approval_reviewed_by' => $reviewer->id,
                    'approval_reviewed_at' => now(),
                    'approval_remarks' => $remarks,
                    'rejection_reason' => $accepted ? null : $review['rejection_reason'],
                    'recommended_action' => $accepted ? null : ($review['recommended_action'] ?? null),
                    'approval_checklist' => null,
                    'status' => $accepted ? 'Pending Mediation' : $case->status,
                ]);
            if ($changed !== 1) {
                throw ValidationException::withMessages(['authentication' => 'This complaint has already been decided or is no longer awaiting review.']);
            }

            $decision = $case->updates()->make([
                'user_id' => $reviewer->id,
                'type' => $event,
                'message' => match (true) {
                    $acceptedOnRegistration => 'Complaint accepted at registration by the '.$reviewerTitle.'. Ready for mediation scheduling.',
                    $accepted => 'Complaint accepted for KP proceedings. Ready for mediation scheduling.',
                    default => 'Complaint rejected for KP proceedings.',
                },
            ]);
            $decision->reviewed_through_update_id = $case->latestReviewableUpdate()->value('case_updates.id');
            $decision->save();

            $this->markViewed($case, $reviewer);
            if ($case->created_by && ! $acceptedOnRegistration) {
                $this->notify($case, $case->created_by, $event);
            }
        }, attempts: 3);
    }

    public function reviewReminder(CaseModel $case): Carbon
    {
        $nonWorkingDays = preg_split('/[\s,]+/', (string) SystemSetting::value('kp_non_working_days', ''), flags: PREG_SPLIT_NO_EMPTY);
        $date = ($case->received_at ?? $case->complaint_date ?? $case->created_at)->copy()->startOfDay()->addWeekday();
        while (in_array($date->toDateString(), $nonWorkingDays, true)) {
            $date->addWeekday();
        }

        return $date;
    }

    private function notify(CaseModel $case, int $userId, string $event): void
    {
        DB::table('case_notifications')->insertOrIgnore([
            'case_id' => $case->id,
            'user_id' => $userId,
            'event' => $event,
            'created_at' => $event === self::REGISTERED ? $case->created_at : now(),
        ]);
    }
}
