<?php

namespace App\Policies\Chat;

use App\Models\Chat\Conversation;
use App\Models\User;

class ConversationPolicy
{
    public function view(User $user, Conversation $conversation): bool
    {
        return $user->hasRole('Admin') || $conversation->customer_id === $user->id;
    }

    public function reply(User $user, Conversation $conversation): bool
    {
        return $user->hasRole('Admin') || $conversation->customer_id === $user->id;
    }
}
