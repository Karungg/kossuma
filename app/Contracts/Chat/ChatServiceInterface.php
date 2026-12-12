<?php

namespace App\Contracts\Chat;

use App\Models\Chat\ChatQuickReply;
use App\Models\Chat\Conversation;
use App\Models\Chat\Message;
use App\Models\User;
use Illuminate\Http\UploadedFile;

interface ChatServiceInterface
{
    public function getOrCreateCustomerConversation(User $customer): Conversation;

    /**
     * @return array<string, mixed>
     */
    public function getCustomerChatPayload(
        User $customer,
        ?int $contextOrderId = null,
        ?int $contextProductId = null,
        bool $markAsRead = true,
    ): array;

    /**
     * @return array<string, mixed>
     */
    public function getAdminInboxPayload(?int $activeConversationId = null, string $search = ''): array;

    /**
     * @param  array<string, mixed>  $data
     */
    public function sendMessage(
        Conversation $conversation,
        User $sender,
        array $data,
        ?UploadedFile $attachment = null,
    ): Message;

    /**
     * @param  array<string, mixed>  $data
     */
    public function createQuickReply(array $data): ChatQuickReply;

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateQuickReply(ChatQuickReply $quickReply, array $data): ChatQuickReply;

    public function deleteQuickReply(ChatQuickReply $quickReply): bool;

    public function getUnreadCountForUser(User $user): int;
}
