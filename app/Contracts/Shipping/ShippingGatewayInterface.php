<?php

namespace App\Contracts\Shipping;

use App\Services\Shipping\DTO\NormalizedShippingEvent;
use App\Services\Shipping\DTO\ShippingBookingPayload;
use App\Services\Shipping\DTO\ShippingBookingResult;
use App\Services\Shipping\DTO\ShippingQuoteRequest;
use App\Services\Shipping\DTO\ShippingRateData;
use Illuminate\Http\Request;

interface ShippingGatewayInterface
{
    public function key(): string;

    public function label(): string;

    public function isConfigured(): bool;

    public function isSimulated(): bool;

    /**
     * @return list<ShippingRateData>
     */
    public function getRates(ShippingQuoteRequest $request): array;

    public function createBooking(ShippingBookingPayload $payload): ShippingBookingResult;

    public function cancelBooking(string $bookingId): bool;

    public function fetchTrackingStatus(string $bookingId, ?string $trackingNumber = null): ?NormalizedShippingEvent;

    public function verifyWebhookSignature(Request $request, string $rawBody): bool;

    /**
     * @param  array<string, mixed>  $payload
     */
    public function parseWebhook(array $payload): NormalizedShippingEvent;
}
