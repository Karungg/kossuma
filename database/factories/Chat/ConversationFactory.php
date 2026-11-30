<?php

namespace Database\Factories\Chat;

use App\Models\Chat\Conversation;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Conversation>
 */
class ConversationFactory extends Factory
{
    protected $model = Conversation::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'customer_id' => User::factory(),
            'last_message_preview' => null,
            'last_message_at' => now(),
            'customer_unread_count' => 0,
            'admin_unread_count' => 0,
        ];
    }
}
