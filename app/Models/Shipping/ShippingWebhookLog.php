<?php

namespace App\Models\Shipping;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $provider
 * @property string|null $booking_id
 * @property string|null $tracking_number
 * @property string|null $event_status
 * @property bool $signature_valid
 * @property string $processing_result
 * @property array<string, mixed> $payload
 * @property CarbonInterface $received_at
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 */
#[Fillable([
    'provider',
    'booking_id',
    'tracking_number',
    'event_status',
    'signature_valid',
    'processing_result',
    'payload',
    'received_at',
])]
class ShippingWebhookLog extends Model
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
