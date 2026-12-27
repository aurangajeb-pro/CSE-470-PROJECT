<?php

namespace App\Policies;

use App\Enums\RoleName;
use App\Models\ReturnRequest;
use App\Models\User;

class ReturnRequestPolicy
{
    public function review(User $user, ReturnRequest $returnRequest): bool
    {
        return $user->isActive() && (
            ($user->hasRole(RoleName::Supplier) && $returnRequest->order->supplier_id === $user->id)
            || $user->hasRole(RoleName::Admin)
        );
    }

    public function receive(User $user, ReturnRequest $returnRequest): bool
    {
        return $user->isActive() && (
            ($user->hasRole(RoleName::Supplier) && $returnRequest->order->supplier_id === $user->id)
            || $user->hasRole(RoleName::Admin)
        );
    }
}
