<?php

namespace App\Models\Chat;

use App\Models\Order\Order;
use App\Models\Product\Product;
use App\Models\User;
use Database\Factories\Chat\MessageFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

/**
 * @property int $id
 * @property int $conversation_id
 * @property string $sender_id
 * @property string $sender_role
 * @property bool $hide_sender_name
 * @property string|null $body
 * @property string|null $attachment_path
 * @property int|null $attached_order_id
 * @property int|null $attached_product_id
 * @property Carbon|null $read_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'conversation_id',
    'sender_id',
    'sender_role',
    'hide_sender_name',
    'body',
    'attachment_path',
    'attached_order_id',
    'attached_product_id',
    'read_at',
])]
class Message extends Model
{
    /** @use HasFactory<MessageFactory> */
    use HasFactory;

    protected static function newFactory(): MessageFactory
    {
        return MessageFactory::new();
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'hide_sender_name' => 'boolean',
            'read_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Conversation, $this>
     */
    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sender_id');
    }

    /**
     * @return BelongsTo<Order, $this>
     */
    public function attachedOrder(): BelongsTo
    {
        return $this->belongsTo(Order::class, 'attached_order_id');
    }

    /**
     * @return BelongsTo<Product, $this>
     */
    public function attachedProduct(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'attached_product_id');
    }

    public function getAttachmentUrl(): ?string
    {
        if (! is_string($this->attachment_path) || trim($this->attachment_path) === '') {
            return null;
        }

        if (str_starts_with($this->attachment_path, 'http://') || str_starts_with($this->attachment_path, 'https://') || str_starts_with($this->attachment_path, '/')) {
            return $this->attachment_path;
        }

        return Storage::disk('public')->url($this->attachment_path);
    }
}
