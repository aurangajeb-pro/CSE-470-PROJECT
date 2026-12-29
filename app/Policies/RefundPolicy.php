<?php

namespace App\Policies;

use App\Enums\RoleName;
use App\Models\Refund;
use App\Models\User;

class RefundPolicy
{
    public function view(User $user, Refund $refund): bool
    {
        return $user->isActive() && (
            $refund->order->buyer_id === $user->id
            || $refund->order->supplier_id === $user->id
            || $user->hasRole(RoleName::Admin)
        );
    }

    public function complete(User $user, Refund $refund): bool
    {
        return $user->isActive() && $user->hasRole(RoleName::Admin);
    }
}
