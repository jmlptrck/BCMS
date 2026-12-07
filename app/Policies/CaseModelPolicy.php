<?php

namespace App\Policies;

use App\Models\CaseModel;
use App\Models\User;

class CaseModelPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->canAccess('view_cases') || $user->canAccess('manage_cases')
            || ($user->status !== 'Inactive' && in_array($user->role, ['Admin', 'Super Admin'], true));
    }

    public function view(User $user, CaseModel $case): bool
    {
        return $this->viewAny($user);
    }

    public function process(User $user, CaseModel $case): bool
    {
        return $this->view($user, $case) && $case->permitsCaseProcessing();
    }

    public function create(User $user): bool
    {
        return $user->canAccess('manage_cases') || $user->canAuthenticateCases();
    }

    public function scheduleHearing(User $user, CaseModel $case): bool
    {
        return $user->canAccess('manage_hearings')
            || ($user->canAuthenticateCases() && $case->created_by === $user->id
                && $case->approval_status === CaseModel::ACCEPTED && $case->status === 'Pending Mediation'
                && ! $case->archived_at && ! $case->closed_at);
    }

    public function decideComplaint(User $user, CaseModel $case): bool
    {
        return $user->canAuthenticateCases() && $case->created_by !== $user->id;
    }

    public function referRejectedComplaint(User $user, CaseModel $case): bool
    {
        return $case->isRejected() && $user->canAccess('manage_rejected_referrals');
    }
}
