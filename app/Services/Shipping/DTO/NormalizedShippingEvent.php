<?php

namespace App\Services\Shipping\DTO;

use App\Enums\Shipping\ShippingEventStatus;
use Carbon\CarbonInterface;

readonly class NormalizedShippingEvent
{
    /**
     * @param  array<string, mixed>  $rawPayload
     */
    public function __construct(
        public string $provider,
        public ?string $bookingId,
        public ?string $trackingNumber,
        public string $externalStatus,
        public ShippingEventStatus $status,
        public string $title,
        public string $description,
        public string $location,
        public ?string $trackingUrl,
        public CarbonInterface $occurredAt,
        public array $rawPayload = [],
    ) {}
}
