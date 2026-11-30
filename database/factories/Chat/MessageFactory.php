<?php

namespace Database\Factories\Chat;

use App\Models\Chat\Conversation;
use App\Models\Chat\Message;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Message>
 */
class MessageFactory extends Factory
{
    protected $model = Message::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'conversation_id' => Conversation::factory(),
            'sender_id' => User::factory(),
            'sender_role' => 'customer',
            'hide_sender_name' => false,
            'body' => fake()->sentence(),
            'attachment_path' => null,
            'attached_order_id' => null,
            'read_at' => null,
        ];
    }

    public function fromAdmin(bool $hideName = false): static
    {
        return $this->state(fn (): array => [
            'sender_role' => 'admin',
            'hide_sender_name' => $hideName,
        ]);
    }
}
