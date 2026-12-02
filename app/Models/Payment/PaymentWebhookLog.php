<?php

namespace App\Models\Payment;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $provider
 * @property string|null $provider_order_id
 * @property string|null $provider_transaction_id
 * @property string|null $transaction_status
 * @property string|null $fraud_status
 * @property string|null $status_code
 * @property bool $signature_valid
 * @property string $processing_result
 * @property array<string, mixed> $payload
 * @property CarbonInterface $received_at
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 */
#[Fillable([
    'provider',
    'provider_order_id',
    'provider_transaction_id',
    'transaction_status',
    'fraud_status',
    'status_code',
    'signature_valid',
    'processing_result',
    'payload',
    'received_at',
])]
class PaymentWebhookLog extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'signature_valid' => 'boolean',
            'payload' => 'array',
            'received_at' => 'datetime',
        ];
    }
}
