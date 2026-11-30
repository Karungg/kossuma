<?php

namespace App\Models\Chat;

use App\Models\User;
use App\Policies\Chat\ConversationPolicy;
use Database\Factories\Chat\ConversationFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UsePolicy;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $customer_id
 * @property string|null $last_message_preview
 * @property Carbon|null $last_message_at
 * @property int $customer_unread_count
 * @property int $admin_unread_count
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'customer_id',
    'last_message_preview',
    'last_message_at',
    'customer_unread_count',
    'admin_unread_count',
])]
#[UsePolicy(ConversationPolicy::class)]
class Conversation extends Model
{
    /** @use HasFactory<ConversationFactory> */
    use HasFactory;

    protected static function newFactory(): ConversationFactory
    {
        return ConversationFactory::new();
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'last_message_at' => 'datetime',
            'customer_unread_count' => 'integer',
            'admin_unread_count' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'customer_id');
    }

    /**
     * @return HasMany<Message, $this>
     */
    public function messages(): HasMany
    {
        return $this->hasMany(Message::class)->orderBy('id');
    }
}
