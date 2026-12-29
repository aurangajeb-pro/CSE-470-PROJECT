<?php

namespace App\Policies;

use App\Enums\RoleName;
use App\Models\Listing;
use App\Models\User;

class ListingPolicy
{
    public function view(User $user, Listing $listing): bool
    {
        return $user->isActive() && ($listing->supplier_id === $user->id || $user->hasRole(RoleName::Admin));
    }

    public function create(User $user): bool
    {
        return $user->isActive() && $user->hasRole(RoleName::Supplier);
    }

    public function update(User $user, Listing $listing): bool
    {
        return $user->isActive() && $user->hasRole(RoleName::Supplier) && $listing->supplier_id === $user->id;
    }
}
