<?php

namespace App\Policies;

use App\Enums\RoleName;
use App\Models\Order;
use App\Models\User;

class OrderPolicy
{
    public function view(User $user, Order $order): bool
    {
        return $user->isActive() && ($order->buyer_id === $user->id || $order->supplier_id === $user->id || $user->hasRole(RoleName::Admin));
    }

    public function manageSupplier(User $user, Order $order): bool
    {
        return $user->isActive() && $user->hasRole(RoleName::Supplier) && $order->supplier_id === $user->id;
    }

    public function manageBuyer(User $user, Order $order): bool
    {
        return $user->isActive() && $order->buyer_id === $user->id;
    }

    public function cancel(User $user, Order $order): bool
    {
        return $user->isActive() && ($order->buyer_id === $user->id || $order->supplier_id === $user->id || $user->hasRole(RoleName::Admin));
    }

    public function complete(User $user, Order $order): bool
    {
        return $user->isActive() && ($order->buyer_id === $user->id || $user->hasRole(RoleName::Admin));
    }
}
