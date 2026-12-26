<?php

namespace App\Policies;

use App\Enums\RoleName;
use App\Models\Quotation;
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

    public function revise(User $user, Rfq $rfq): bool
    {
        return $user->isActive() && (
            ($rfq->buyer_id === $user->id && $user->hasRole(RoleName::BulkBuyer))
            || ($rfq->supplier_id === $user->id && $user->hasRole(RoleName::Supplier))
        );
    }

    public function respond(User $user, Rfq $rfq, Quotation $quotation): bool
    {
        return $quotation->rfq_id === $rfq->id
            && $user->id !== $quotation->offered_by_user_id
            && $this->revise($user, $rfq);
    }

    public function cancel(User $user, Rfq $rfq): bool
    {
        return $user->isActive() && ($rfq->buyer_id === $user->id || $rfq->supplier_id === $user->id);
    }
}
