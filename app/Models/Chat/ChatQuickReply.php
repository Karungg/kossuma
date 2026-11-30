<?php

namespace App\Models\Chat;

use Database\Factories\Chat\ChatQuickReplyFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $audience
 * @property string $label
 * @property string $body
 * @property int $sort_order
 * @property bool $is_active
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'audience',
    'label',
    'body',
    'sort_order',
    'is_active',
])]
class ChatQuickReply extends Model
{
    /** @use HasFactory<ChatQuickReplyFactory> */
    use HasFactory;

    public const AUDIENCE_CUSTOMER = 'customer';

    public const AUDIENCE_ADMIN = 'admin';

    protected static function newFactory(): ChatQuickReplyFactory
    {
        return ChatQuickReplyFactory::new();
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'sort_order' => 'integer',
            'is_active' => 'boolean',
        ];
    }
}
