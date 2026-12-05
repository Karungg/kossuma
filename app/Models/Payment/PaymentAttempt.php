<?php

namespace App\Models\Payment;

use App\Enums\Payment\PaymentAttemptStatus;
use App\Models\Order\Order;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $order_id
 * @property int $attempt_number
 * @property string $provider
 * @property string $provider_order_id
 * @property string|null $provider_transaction_id
 * @property string|null $client_token
 * @property string|null $redirect_url
 * @property int $gross_amount
 * @property PaymentAttemptStatus $status
 * @property string|null $payment_type
 * @property string|null $provider_status
 * @property string|null $fraud_status
 * @property CarbonInterface|null $expires_at
 * @property CarbonInterface|null $last_synced_at
 * @property string|null $failure_reason
 * @property array<string, mixed>|null $metadata
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 */
#[Fillable([
    'order_id',
    'attempt_number',
    'provider',
    'provider_order_id',
    'provider_transaction_id',
    'client_token',
    'redirect_url',
    'gross_amount',
    'status',
    'payment_type',
    'provider_status',
    'fraud_status',
    'expires_at',
    'last_synced_at',
    'failure_reason',
    'metadata',
])]
class PaymentAttempt extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'attempt_number' => 'integer',
            'gross_amount' => 'integer',
            'status' => PaymentAttemptStatus::class,
            'expires_at' => 'datetime',
            'last_synced_at' => 'datetime',
            'metadata' => 'array',
        ];
    }

    /**
     * @return BelongsTo<Order, $this>
     */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function hasUsableSession(): bool
    {
        if ($this->status !== PaymentAttemptStatus::AwaitingPayment) {
            return false;
        }

        if ($this->expires_at instanceof CarbonInterface && $this->expires_at->isPast()) {
            return false;
        }

        if ($this->provider === 'mock') {
            return true;
        }

        $hasClientToken = is_string($this->client_token) && $this->client_token !== '';
        $hasRedirectUrl = is_string($this->redirect_url) && $this->redirect_url !== '';

        return $hasClientToken || $hasRedirectUrl;
    }
}
