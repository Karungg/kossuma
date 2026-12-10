<?php

namespace App\Policies\ReturnOrder;

use App\Models\ReturnOrder\ReturnRequest;
use App\Models\User;

class ReturnRequestPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasRole('Admin');
    }

    public function viewAdmin(User $user, ReturnRequest $returnRequest): bool
    {
        return $user->hasRole('Admin');
    }

    public function manage(User $user, ReturnRequest $returnRequest): bool
    {
        return $user->hasRole('Admin');
    }

    public function view(User $user, ReturnRequest $returnRequest): bool
    {
        return $returnRequest->user_id === $user->id;
    }

    public function shipBack(User $user, ReturnRequest $returnRequest): bool
    {
        return $returnRequest->user_id === $user->id;
    }
}
