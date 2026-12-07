<?php

namespace App\Policies\Promotion;

use App\Models\Promotion\Voucher;
use App\Models\User;

class VoucherPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasRole('Admin');
    }

    public function view(User $user, Voucher $voucher): bool
    {
        return $user->hasRole('Admin');
    }

    public function create(User $user): bool
    {
        return $user->hasRole('Admin');
    }

    public function update(User $user, Voucher $voucher): bool
    {
        return $user->hasRole('Admin');
    }

    public function delete(User $user, Voucher $voucher): bool
    {
        return $user->hasRole('Admin');
    }
}
