<?php

namespace App\Services\Shipping\DTO;

readonly class ShippingBookingResult
{
    /**
     * @param  array<string, mixed>  $rawPayload
     */
    public function __construct(
        public string $provider,
        public string $bookingId,
        public string $trackingNumber,
        public ?string $trackingUrl,
        public string $courierName,
        public string $status,
        public array $rawPayload = [],
    ) {}
}
