<?php

namespace App\Policies;

use App\Models\AnnualCasePresentation;
use App\Models\User;

class AnnualCasePresentationPolicy
{
    public function manageRecords(User $user): bool
    {
        return $user->status === 'Active' && $user->hasRole('Administrator');
    }

    public function delete(User $user, AnnualCasePresentation $packet): bool
    {
        return $this->manageRecords($user);
    }

    public function restore(User $user, AnnualCasePresentation $packet): bool
    {
        return $this->manageRecords($user);
    }
}
