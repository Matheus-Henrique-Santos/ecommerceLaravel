<?php

namespace App\Policies;

use App\Models\Order;
use App\Models\User;

class OrderPolicy
{
    /**
     * Customers only see their own orders; admins can see any order.
     */
    public function view(User $user, Order $order): bool
    {
        return $user->isAdmin() || $order->user_id === $user->id;
    }

    /**
     * The back-office list, with the orders of every customer.
     */
    public function viewAny(User $user): bool
    {
        return $user->isAdmin();
    }

    /**
     * Ship, deliver, cancel, record returns and refunds.
     */
    public function manage(User $user, Order $order): bool
    {
        return $user->isAdmin();
    }
}
