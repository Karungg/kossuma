<?php

namespace App\Policies\Order;

use App\Models\Order\Order;
use App\Models\User;

class OrderPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasRole('Admin');
    }

    public function viewAdmin(User $user, Order $order): bool
    {
        return $user->hasRole('Admin');
    }

    public function manage(User $user, Order $order): bool
    {
        return $user->hasRole('Admin');
    }

    public function view(User $user, Order $order): bool
    {
        return $order->user_id === $user->id;
    }

    public function cancel(User $user, Order $order): bool
    {
        return $order->user_id === $user->id;
    }

    public function confirmReceived(User $user, Order $order): bool
    {
        return $order->user_id === $user->id;
    }

    public function buyAgain(User $user, Order $order): bool
    {
        return $order->user_id === $user->id;
    }

    public function review(User $user, Order $order): bool
    {
        return $order->user_id === $user->id;
    }

    public function requestReturn(User $user, Order $order): bool
    {
        return $order->user_id === $user->id;
    }
}
