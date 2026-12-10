<?php

namespace App\Models\Order;

use App\Enums\Order\OrderStatus;
use App\Models\Payment\PaymentAttempt;
use App\Models\Promotion\Voucher;
use App\Models\Promotion\VoucherUsage;
use App\Models\ReturnOrder\ReturnRequest;
use App\Models\User;
use App\Policies\Order\OrderPolicy;
use Carbon\CarbonInterface;
use Database\Factories\Order\OrderFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UsePolicy;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * @property int $id
 * @property string $order_number
 * @property string $user_id
 * @property string|null $idempotency_key
 * @property OrderStatus $status
 * @property bool $has_preorder
 * @property CarbonInterface|null $estimated_dispatch_date
 * @property string $payment_method
 * @property string|null $payment_provider
 * @property string|null $payment_channel
 * @property string $payment_status
 * @property CarbonInterface|null $payment_due_at
 * @property string|null $payment_reference
 * @property string|null $provider_transaction_id
 * @property string|null $payment_redirect_url
 * @property string $shipping_method
 * @property string|null $shipping_provider
 * @property string|null $shipping_courier
 * @property string|null $shipping_courier_code
 * @property string|null $shipping_service_code
 * @property string|null $shipping_booking_id
 * @property string|null $tracking_number
 * @property string|null $tracking_url
 * @property array<string, mixed> $shipping_address_snapshot
 * @property int $subtotal
 * @property int $shipping_fee
 * @property int $discount_amount
 * @property int $service_fee
 * @property int $total_amount
 * @property int|null $voucher_id
 * @property string|null $voucher_code
 * @property string|null $customer_note
 * @property string|null $cancellation_reason
 * @property CarbonInterface|null $paid_at
 * @property CarbonInterface|null $shipped_at
 * @property CarbonInterface|null $completed_at
 * @property CarbonInterface|null $cancelled_at
 * @property CarbonInterface|null $stock_restored_at
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 */
#[Fillable([
    'order_number',
    'user_id',
    'idempotency_key',
    'status',
    'has_preorder',
    'estimated_dispatch_date',
    'payment_method',
    'payment_provider',
    'payment_channel',
    'payment_status',
    'payment_due_at',
    'payment_reference',
    'provider_transaction_id',
    'payment_redirect_url',
    'shipping_method',
    'shipping_provider',
    'shipping_courier',
    'shipping_courier_code',
    'shipping_service_code',
    'shipping_booking_id',
    'tracking_number',
    'tracking_url',
    'shipping_address_snapshot',
    'subtotal',
    'shipping_fee',
    'discount_amount',
    'service_fee',
    'total_amount',
    'voucher_id',
    'voucher_code',
    'customer_note',
    'cancellation_reason',
    'paid_at',
    'shipped_at',
    'completed_at',
    'cancelled_at',
    'stock_restored_at',
])]
#[UsePolicy(OrderPolicy::class)]
class Order extends Model
{
    /** @use HasFactory<OrderFactory> */
    use HasFactory;

    protected static function newFactory(): OrderFactory
    {
        return OrderFactory::new();
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => OrderStatus::class,
            'has_preorder' => 'boolean',
            'estimated_dispatch_date' => 'date',
            'shipping_address_snapshot' => 'array',
            'subtotal' => 'integer',
            'shipping_fee' => 'integer',
            'discount_amount' => 'integer',
            'service_fee' => 'integer',
            'total_amount' => 'integer',
            'voucher_id' => 'integer',
            'payment_due_at' => 'datetime',
            'paid_at' => 'datetime',
            'shipped_at' => 'datetime',
            'completed_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'stock_restored_at' => 'datetime',
        ];
    }

    public function isOnlinePayment(): bool
    {
        return $this->payment_method === 'online';
    }

    /**
     * @return BelongsTo<Voucher, $this>
     */
    public function voucher(): BelongsTo
    {
        return $this->belongsTo(Voucher::class);
    }

    /**
     * @return HasOne<VoucherUsage, $this>
     */
    public function voucherUsage(): HasOne
    {
        return $this->hasOne(VoucherUsage::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return HasMany<OrderItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class)->orderBy('id');
    }

    /**
     * @return HasMany<PaymentAttempt, $this>
     */
    public function paymentAttempts(): HasMany
    {
        return $this->hasMany(PaymentAttempt::class)
            ->orderByDesc('attempt_number')
            ->orderByDesc('id');
    }

    /**
     * @return HasOne<PaymentAttempt, $this>
     */
    public function latestPaymentAttempt(): HasOne
    {
        return $this->hasOne(PaymentAttempt::class)->latestOfMany('attempt_number');
    }

    /**
     * @return HasMany<OrderStatusHistory, $this>
     */
    public function statusHistories(): HasMany
    {
        return $this->hasMany(OrderStatusHistory::class)
            ->orderByDesc('occurred_at')
            ->orderByDesc('id');
    }

    /**
     * @return HasMany<ReturnRequest, $this>
     */
    public function returnRequests(): HasMany
    {
        return $this->hasMany(ReturnRequest::class)->orderByDesc('id');
    }

    /**
     * @return HasOne<ReturnRequest, $this>
     */
    public function latestReturnRequest(): HasOne
    {
        return $this->hasOne(ReturnRequest::class)->latestOfMany('id');
    }

    /**
     * @return HasMany<OrderInternalNote, $this>
     */
    public function internalNotes(): HasMany
    {
        return $this->hasMany(OrderInternalNote::class)
            ->orderByDesc('created_at')
            ->orderByDesc('id');
    }
}
