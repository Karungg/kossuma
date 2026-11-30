<?php

namespace App\Services\Chat;

use App\Contracts\Chat\ChatServiceInterface;
use App\Enums\Order\OrderStatus;
use App\Models\Chat\ChatQuickReply;
use App\Models\Chat\Conversation;
use App\Models\Chat\Message;
use App\Models\Order\Order;
use App\Models\Order\OrderItem;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ChatService implements ChatServiceInterface
{
    public function getOrCreateCustomerConversation(User $customer): Conversation
    {
        return Conversation::query()->firstOrCreate(
            ['customer_id' => $customer->id],
            [
                'customer_unread_count' => 0,
                'admin_unread_count' => 0,
            ],
        );
    }

    public function getCustomerChatPayload(User $customer, ?int $contextOrderId = null, bool $markAsRead = true): array
    {
        $conversation = $this->getOrCreateCustomerConversation($customer);

        if ($markAsRead && $conversation->customer_unread_count > 0) {
            $conversation->messages()
                ->where('sender_role', 'admin')
                ->whereNull('read_at')
                ->update(['read_at' => now()]);

            $conversation->forceFill(['customer_unread_count' => 0])->save();
        }

        $messages = $conversation->messages()
            ->with([
                'sender:id,name',
                'attachedOrder.items',
            ])
            ->get()
            ->map(fn (Message $message): array => $this->formatMessage($message, forAdmin: false))
            ->values()
            ->all();

        $pendingShipmentOrders = Order::query()
            ->with('items')
            ->where('user_id', $customer->id)
            ->where('payment_status', 'paid')
            ->where('status', OrderStatus::Processing->value)
            ->orderByDesc('paid_at')
            ->orderByDesc('id')
            ->get()
            ->map(fn (Order $order): array => $this->formatOrderContext($order))
            ->values()
            ->all();

        $selectedOrderContext = null;

        if ($contextOrderId !== null) {
            foreach ($pendingShipmentOrders as $orderContext) {
                if ($orderContext['id'] === $contextOrderId) {
                    $selectedOrderContext = $orderContext;
                    break;
                }
            }
        }

        $quickReplies = ChatQuickReply::query()
            ->where('audience', ChatQuickReply::AUDIENCE_CUSTOMER)
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get()
            ->map(fn (ChatQuickReply $reply): array => $this->formatQuickReply($reply))
            ->values()
            ->all();

        return [
            'conversation' => [
                'id' => $conversation->id,
                'unreadCount' => $conversation->customer_unread_count,
                'lastMessageAtLabel' => $this->formatTimestamp($conversation->last_message_at),
            ],
            'messages' => $messages,
            'pendingShipmentOrders' => $pendingShipmentOrders,
            'selectedOrderContext' => $selectedOrderContext,
            'quickReplies' => $quickReplies,
        ];
    }

    public function getAdminInboxPayload(?int $activeConversationId = null, string $search = ''): array
    {
        $trimmedSearch = trim($search);

        $conversationsQuery = Conversation::query()
            ->with([
                'customer:id,name,email,phone,avatar_path',
            ])
            ->where(static function (Builder $query): void {
                $query->whereNotNull('last_message_at')
                    ->orWhereHas('messages');
            })
            ->orderByDesc('last_message_at')
            ->orderByDesc('id');

        if ($trimmedSearch !== '') {
            $conversationsQuery->where(static function (Builder $query) use ($trimmedSearch): void {
                $query->where('last_message_preview', 'like', "%{$trimmedSearch}%")
                    ->orWhereHas('customer', static function (Builder $customerQuery) use ($trimmedSearch): void {
                        $customerQuery->where('name', 'like', "%{$trimmedSearch}%")
                            ->orWhere('email', 'like', "%{$trimmedSearch}%")
                            ->orWhere('phone', 'like', "%{$trimmedSearch}%");
                    })
                    ->orWhereHas('messages.attachedOrder', static function (Builder $orderQuery) use ($trimmedSearch): void {
                        $orderQuery->where('order_number', 'like', "%{$trimmedSearch}%");
                    });
            });
        }

        $conversations = $conversationsQuery->get();

        $activeConversation = null;

        if ($activeConversationId !== null) {
            $activeConversation = $conversations->firstWhere('id', $activeConversationId)
                ?? Conversation::query()
                    ->with('customer:id,name,email,phone,avatar_path')
                    ->find($activeConversationId);
        } elseif ($conversations->isNotEmpty()) {
            $activeConversation = $conversations->first();
        }

        $messages = [];
        $activeCustomerPendingOrders = [];

        if ($activeConversation instanceof Conversation) {
            if ($activeConversation->admin_unread_count > 0) {
                $activeConversation->messages()
                    ->where('sender_role', 'customer')
                    ->whereNull('read_at')
                    ->update(['read_at' => now()]);

                $activeConversation->forceFill(['admin_unread_count' => 0])->save();
            }

            $messages = $activeConversation->messages()
                ->with([
                    'sender:id,name',
                    'attachedOrder.items',
                ])
                ->get()
                ->map(fn (Message $message): array => $this->formatMessage($message, forAdmin: true))
                ->values()
                ->all();

            $activeCustomerPendingOrders = Order::query()
                ->with('items')
                ->where('user_id', $activeConversation->customer_id)
                ->where('payment_status', 'paid')
                ->where('status', OrderStatus::Processing->value)
                ->orderByDesc('paid_at')
                ->orderByDesc('id')
                ->get()
                ->map(fn (Order $order): array => $this->formatOrderContext($order))
                ->values()
                ->all();
        }

        $adminQuickReplies = ChatQuickReply::query()
            ->where('audience', ChatQuickReply::AUDIENCE_ADMIN)
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get()
            ->map(fn (ChatQuickReply $reply): array => $this->formatQuickReply($reply))
            ->values()
            ->all();

        $allQuickReplies = ChatQuickReply::query()
            ->orderBy('audience')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get()
            ->map(fn (ChatQuickReply $reply): array => $this->formatQuickReply($reply))
            ->values()
            ->all();

        return [
            'filters' => [
                'search' => $trimmedSearch,
                'conversation' => $activeConversation instanceof Conversation ? $activeConversation->id : null,
            ],
            'stats' => [
                'totalConversations' => $conversations->count(),
                'unreadTotal' => (int) Conversation::query()->sum('admin_unread_count'),
            ],
            'conversations' => $conversations
                ->map(fn (Conversation $item): array => $this->formatConversationListItem($item))
                ->values()
                ->all(),
            'activeConversation' => $activeConversation instanceof Conversation
                ? [
                    ...$this->formatConversationListItem($activeConversation),
                    'pendingShipmentOrders' => $activeCustomerPendingOrders,
                ]
                : null,
            'messages' => $messages,
            'quickReplies' => $adminQuickReplies,
            'allQuickReplies' => $allQuickReplies,
        ];
    }

    public function sendMessage(
        Conversation $conversation,
        User $sender,
        array $data,
        ?UploadedFile $attachment = null,
    ): Message {
        $isAdmin = $sender->hasRole('Admin');
        $body = is_string($data['body'] ?? null) ? trim($data['body']) : '';
        $attachedOrderId = isset($data['attached_order_id']) && $data['attached_order_id'] !== ''
            ? (int) $data['attached_order_id']
            : null;
        $hideSenderName = $isAdmin && (bool) ($data['hide_sender_name'] ?? false);

        $attachedOrder = null;

        if ($attachedOrderId !== null) {
            $attachedOrder = Order::query()
                ->whereKey($attachedOrderId)
                ->where('user_id', $conversation->customer_id)
                ->where('payment_status', 'paid')
                ->where('status', OrderStatus::Processing->value)
                ->first();

            if (! $attachedOrder instanceof Order) {
                throw ValidationException::withMessages([
                    'attached_order_id' => 'Pesanan tidak ditemukan atau tidak sedang menunggu pengiriman.',
                ]);
            }
        }

        if ($body === '' && ! $attachment instanceof UploadedFile && ! $attachedOrder instanceof Order) {
            throw ValidationException::withMessages([
                'body' => 'Tulis pesan, pilih foto, atau lampirkan pesanan terlebih dahulu.',
            ]);
        }

        $attachmentPath = null;

        if ($attachment instanceof UploadedFile) {
            $storedPath = $attachment->store('chat-attachments/'.now()->format('Y/m'), 'public');
            $attachmentPath = is_string($storedPath) ? $storedPath : null;
        }

        $preview = $body !== ''
            ? Str::limit($body, 120)
            : ($attachmentPath !== null
                ? 'Mengirim foto'
                : ($attachedOrder instanceof Order ? 'Menanyakan pesanan '.$attachedOrder->order_number : 'Pesan baru'));

        return DB::transaction(function () use (
            $conversation,
            $sender,
            $isAdmin,
            $hideSenderName,
            $body,
            $attachmentPath,
            $attachedOrder,
            $preview,
        ): Message {
            $message = Message::query()->create([
                'conversation_id' => $conversation->id,
                'sender_id' => $sender->id,
                'sender_role' => $isAdmin ? 'admin' : 'customer',
                'hide_sender_name' => $hideSenderName,
                'body' => $body !== '' ? $body : null,
                'attachment_path' => $attachmentPath,
                'attached_order_id' => $attachedOrder instanceof Order ? $attachedOrder->id : null,
            ]);

            $updates = [
                'last_message_preview' => $preview,
                'last_message_at' => now(),
            ];

            if ($isAdmin) {
                $updates['customer_unread_count'] = $conversation->customer_unread_count + 1;
            } else {
                $updates['admin_unread_count'] = $conversation->admin_unread_count + 1;
            }

            $conversation->forceFill($updates)->save();

            return $message->load(['sender:id,name', 'attachedOrder.items']);
        });
    }

    public function createQuickReply(array $data): ChatQuickReply
    {
        return ChatQuickReply::query()->create([
            'audience' => (string) $data['audience'],
            'label' => trim((string) $data['label']),
            'body' => trim((string) $data['body']),
            'sort_order' => (int) ($data['sort_order'] ?? 0),
            'is_active' => (bool) ($data['is_active'] ?? true),
        ]);
    }

    public function updateQuickReply(ChatQuickReply $quickReply, array $data): ChatQuickReply
    {
        $quickReply->forceFill([
            'audience' => (string) $data['audience'],
            'label' => trim((string) $data['label']),
            'body' => trim((string) $data['body']),
            'sort_order' => (int) ($data['sort_order'] ?? $quickReply->sort_order),
            'is_active' => (bool) ($data['is_active'] ?? $quickReply->is_active),
        ])->save();

        return $quickReply->refresh();
    }

    public function deleteQuickReply(ChatQuickReply $quickReply): bool
    {
        return (bool) $quickReply->delete();
    }

    public function getUnreadCountForUser(User $user): int
    {
        if ($user->hasRole('Admin')) {
            return (int) Conversation::query()->sum('admin_unread_count');
        }

        return (int) (Conversation::query()
            ->where('customer_id', $user->id)
            ->value('customer_unread_count') ?? 0);
    }

    /**
     * @return array<string, mixed>
     */
    private function formatConversationListItem(Conversation $conversation): array
    {
        $customer = $conversation->customer;

        return [
            'id' => $conversation->id,
            'customer' => [
                'id' => $customer instanceof User ? $customer->id : $conversation->customer_id,
                'name' => $customer instanceof User ? $customer->name : 'Pelanggan',
                'email' => $customer instanceof User ? $customer->email : '',
                'phone' => $customer instanceof User ? ($customer->phone ?? '') : '',
                'avatarUrl' => $customer instanceof User ? $customer->getAvatarUrl() : null,
            ],
            'lastMessagePreview' => $conversation->last_message_preview ?? 'Belum ada pesan',
            'lastMessageAtLabel' => $this->formatTimestamp($conversation->last_message_at),
            'unreadCount' => $conversation->admin_unread_count,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function formatMessage(Message $message, bool $forAdmin): array
    {
        $isFromAdmin = $message->sender_role === 'admin';
        $senderName = $message->sender instanceof User ? $message->sender->name : null;

        if ($isFromAdmin) {
            if ($forAdmin) {
                $displayName = $senderName ?? 'Admin Kossuma Bogor';
            } else {
                $displayName = $message->hide_sender_name
                    ? 'Admin Kossuma Bogor'
                    : ($senderName ?? 'Admin Kossuma Bogor');
            }
        } else {
            $displayName = $senderName ?? 'Pelanggan';
        }

        return [
            'id' => $message->id,
            'senderRole' => $message->sender_role,
            'senderDisplayName' => $displayName,
            'isSenderNameHidden' => $isFromAdmin && $message->hide_sender_name,
            'body' => $message->body,
            'attachmentUrl' => $message->getAttachmentUrl(),
            'attachedOrder' => $message->attachedOrder instanceof Order
                ? $this->formatOrderContext($message->attachedOrder)
                : null,
            'createdAtLabel' => $this->formatTimestamp($message->created_at),
            'isRead' => $message->read_at !== null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function formatOrderContext(Order $order): array
    {
        /** @var OrderItem|null $firstItem */
        $firstItem = $order->items->first();
        $totalUnits = (int) $order->items->sum('quantity');

        return [
            'id' => $order->id,
            'orderNumber' => $order->order_number,
            'status' => $order->status->value,
            'statusLabel' => $order->status->label(),
            'paymentStatus' => $order->payment_status,
            'totalAmount' => $order->total_amount,
            'itemCount' => $order->items->count(),
            'totalUnits' => $totalUnits,
            'firstProductName' => $firstItem instanceof OrderItem ? $firstItem->product_name : 'Pesanan Kossuma Bogor',
            'firstProductImageUrl' => $firstItem instanceof OrderItem ? $firstItem->product_image_path : null,
            'createdAtLabel' => $this->formatTimestamp($order->created_at),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function formatQuickReply(ChatQuickReply $reply): array
    {
        return [
            'id' => $reply->id,
            'audience' => $reply->audience,
            'label' => $reply->label,
            'body' => $reply->body,
            'sortOrder' => $reply->sort_order,
            'isActive' => $reply->is_active,
        ];
    }

    private function formatTimestamp(?CarbonInterface $timestamp): string
    {
        if (! $timestamp instanceof CarbonInterface) {
            return '';
        }

        $local = $timestamp->timezone('Asia/Jakarta');

        if ($local->isToday()) {
            return $local->format('H:i');
        }

        return $local->format('d M, H:i');
    }
}
