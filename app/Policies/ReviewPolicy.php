<?php

namespace App\Policies;

use App\Enums\RoleName;
use App\Models\Review;
use App\Models\User;

class ReviewPolicy
{
    public function moderate(User $user, Review $review): bool
    {
        return $user->isActive() && $user->hasRole(RoleName::Admin);
    }
}
