<?php

namespace App\Policies;

use App\Enums\RoleName;
use App\Models\BusinessVerification;
use App\Models\User;

class BusinessVerificationPolicy
{
    public function viewDocument(User $user, BusinessVerification $verification): bool
    {
        return $user->isActive() && ($verification->user_id === $user->id || $user->hasRole(RoleName::Admin));
    }

    public function review(User $user, BusinessVerification $verification): bool
    {
        return $user->isActive() && $user->hasRole(RoleName::Admin);
    }
}
