<?php

namespace App\Policies;

use App\Enums\RoleName;
use App\Models\Batch;
use App\Models\User;

class BatchPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isActive() && ($user->hasRole(RoleName::Supplier) || $user->hasRole(RoleName::Admin));
    }

    public function view(User $user, Batch $batch): bool
    {
        return $user->isActive() && ($batch->supplier_id === $user->id || $user->hasRole(RoleName::Admin));
    }

    public function create(User $user): bool
    {
        return $user->isActive() && $user->hasRole(RoleName::Supplier);
    }

    public function update(User $user, Batch $batch): bool
    {
        return $user->isActive() && $user->hasRole(RoleName::Supplier) && $batch->supplier_id === $user->id;
    }
}
