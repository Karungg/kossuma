<?php

namespace App\Policies\Promotion;

use App\Models\Promotion\ScheduledDiscount;
use App\Models\User;

class ScheduledDiscountPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasRole('Admin');
    }

    public function view(User $user, ScheduledDiscount $scheduledDiscount): bool
    {
        return $user->hasRole('Admin');
    }

    public function create(User $user): bool
    {
        return $user->hasRole('Admin');
    }

    public function update(User $user, ScheduledDiscount $scheduledDiscount): bool
    {
        return $user->hasRole('Admin');
    }

    public function delete(User $user, ScheduledDiscount $scheduledDiscount): bool
    {
        return $user->hasRole('Admin');
    }
}
