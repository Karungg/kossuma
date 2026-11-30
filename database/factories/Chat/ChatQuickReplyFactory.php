<?php

namespace Database\Factories\Chat;

use App\Models\Chat\ChatQuickReply;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ChatQuickReply>
 */
class ChatQuickReplyFactory extends Factory
{
    protected $model = ChatQuickReply::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'audience' => ChatQuickReply::AUDIENCE_CUSTOMER,
            'label' => fake()->words(3, true),
            'body' => fake()->sentence(),
            'sort_order' => 0,
            'is_active' => true,
        ];
    }
}
