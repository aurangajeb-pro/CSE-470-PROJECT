<?php

namespace App\Policies;

use App\Enums\RoleName;
use App\Models\Rfq;
use App\Models\User;

class RfqPolicy
{
    public function view(User $user, Rfq $rfq): bool
    {
        return $user->isActive() && ($rfq->buyer_id === $user->id || $rfq->supplier_id === $user->id || $user->hasRole(RoleName::Admin));
    }

    public function create(User $user): bool
    {
        return $user->isActive() && $user->hasRole(RoleName::BulkBuyer);
    }

    public function cancel(User $user, Rfq $rfq): bool
    {
        return $user->isActive() && ($rfq->buyer_id === $user->id || $rfq->supplier_id === $user->id);
    }
}
