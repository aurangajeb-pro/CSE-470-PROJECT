<?php

namespace App\Policies;

use App\Enums\RoleName;
use App\Models\Dispute;
use App\Models\User;

class DisputePolicy
{
    public function view(User $user, Dispute $dispute): bool
    {
        return $user->isActive() && (
            $dispute->order->buyer_id === $user->id
            || $dispute->order->supplier_id === $user->id
            || $user->hasRole(RoleName::Admin)
        );
    }

    public function update(User $user, Dispute $dispute): bool
    {
        return $this->view($user, $dispute);
    }

    public function resolve(User $user, Dispute $dispute): bool
    {
        return $user->isActive() && $user->hasRole(RoleName::Admin);
    }
}
