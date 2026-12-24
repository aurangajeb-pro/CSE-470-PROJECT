<?php

namespace App\Policies;

use App\Enums\RoleName;
use App\Models\Payment;
use App\Models\User;

class PaymentPolicy
{
    public function view(User $user, Payment $payment): bool
    {
        return $user->isActive() && (
            $payment->order->buyer_id === $user->id
            || $payment->order->supplier_id === $user->id
            || $user->hasRole(RoleName::Admin)
        );
    }

    public function review(User $user, Payment $payment): bool
    {
        return $user->isActive() && $user->hasRole(RoleName::Admin);
    }
}
