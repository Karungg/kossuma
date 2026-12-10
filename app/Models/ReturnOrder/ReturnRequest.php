<?php

namespace App\Models\ReturnOrder;

use App\Enums\ReturnOrder\ReturnReasonCategory;
use App\Enums\ReturnOrder\ReturnResolutionType;
use App\Enums\ReturnOrder\ReturnStatus;
use App\Models\Order\Order;
use App\Models\Product\Product;
use App\Models\User;
use App\Policies\ReturnOrder\ReturnRequestPolicy;
use Database\Factories\ReturnOrder\ReturnRequestFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UsePolicy;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $return_number
 * @property int $order_id
 * @property string $user_id
 * @property ReturnReasonCategory $reason_category
 * @property ReturnResolutionType $resolution_type
 * @property ReturnStatus $status
 * @property string $customer_description
 * @property list<array{path: string, original_name: string, mime_type: string, type: string}> $evidence_files
 * @property string|null $admin_decision_notes
 * @property string|null $resolved_by
 * @property int $refund_amount
 * @property bool $requires_return_shipment
 * @property string|null $return_courier_name
 * @property string|null $return_tracking_number
 * @property string|null $exchange_courier_name
 * @property string|null $exchange_tracking_number
 * @property Carbon|null $approved_at
 * @property Carbon|null $shipped_back_at
 * @property Carbon|null $resolved_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Order $order
 * @property-read User $user
 * @property-read User|null $resolver
 * @property-read Collection<int, ReturnRequestItem> $items
 */
#[Fillable([
    'return_number',
    'order_id',
    'user_id',
    'reason_category',
    'resolution_type',
    'status',
    'customer_description',
    'evidence_files',
    'admin_decision_notes',
    'resolved_by',
    'refund_amount',
    'requires_return_shipment',
    'return_courier_name',
    'return_tracking_number',
    'exchange_courier_name',
    'exchange_tracking_number',
    'approved_at',
    'shipped_back_at',
    'resolved_at',
])]
#[UsePolicy(ReturnRequestPolicy::class)]
class ReturnRequest extends Model
{
    /** @use HasFactory<ReturnRequestFactory> */
    use HasFactory;

    protected static function newFactory(): ReturnRequestFactory
    {
        return ReturnRequestFactory::new();
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'reason_category' => ReturnReasonCategory::class,
            'resolution_type' => ReturnResolutionType::class,
            'status' => ReturnStatus::class,
            'evidence_files' => 'array',
            'refund_amount' => 'integer',
            'requires_return_shipment' => 'boolean',
            'approved_at' => 'datetime',
            'shipped_back_at' => 'datetime',
            'resolved_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Order, $this>
     */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function resolver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resolved_by');
    }

    /**
     * @return HasMany<ReturnRequestItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(ReturnRequestItem::class)->orderBy('id');
    }

    /**
     * @return list<array{url: string, originalName: string, mimeType: string, type: string}>
     */
    public function resolvedEvidenceFiles(): array
    {
        $files = $this->evidence_files;
        $resolved = [];

        foreach ($files as $entry) {
            $path = $entry['path'];

            if ($path === '') {
                continue;
            }

            $url = Product::resolveImageUrl($path, false) ?? $path;

            $resolved[] = [
                'url' => $url,
                'originalName' => $entry['original_name'],
                'mimeType' => $entry['mime_type'],
                'type' => $entry['type'],
            ];
        }

        return $resolved;
    }
}
