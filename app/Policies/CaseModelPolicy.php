<?php

namespace App\Policies;

use App\Models\CaseModel;
use App\Models\User;

class CaseModelPolicy
{
    public function manageRecords(User $user): bool
    {
        return $user->status === 'Active' && $user->hasRole('Administrator');
    }

    public function delete(User $user, CaseModel $case): bool
    {
        return $this->manageRecords($user);
    }

    public function restore(User $user, CaseModel $case): bool
    {
        return $this->manageRecords($user);
    }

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
        return $user->canAccess('manage_cases');
    }

    public function scheduleHearing(User $user, CaseModel $case): bool
    {
        return $user->canAccess('manage_hearings');
    }

    public function referRejectedComplaint(User $user, CaseModel $case): bool
    {
        return $case->isRejected() && $user->canAccess('manage_rejected_referrals');
    }
}
