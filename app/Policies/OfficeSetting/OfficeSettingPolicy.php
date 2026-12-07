<?php

namespace App\Policies\OfficeSetting;

use App\Models\User;

class OfficeSettingPolicy
{
    public function manage(User $user): bool
    {
        return $user->hasRole('Admin');
    }
}
