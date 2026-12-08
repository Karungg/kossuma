<?php

namespace App\Services\Shipping\Drivers;

use App\Contracts\Shipping\ShippingGatewayInterface;
use App\Enums\Shipping\ShippingEventStatus;
use App\Exceptions\Shipping\ShippingGatewayException;
use App\Services\Shipping\DTO\NormalizedShippingEvent;
use App\Services\Shipping\DTO\ShippingBookingPayload;
use App\Services\Shipping\DTO\ShippingBookingResult;
use App\Services\Shipping\DTO\ShippingQuoteRequest;
use App\Services\Shipping\DTO\ShippingRateData;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

class MockShippingGateway implements ShippingGatewayInterface
{
    public function key(): string
    {
        return 'mock';
    }

    public function label(): string
    {
        return (string) config('shipping.drivers.mock.label', 'Simulasi Kurir Lokal');
    }

    public function isConfigured(): bool
    {
        return ! app()->isProduction();
    }

    public function isSimulated(): bool
    {
        return true;
    }

    public function getRates(ShippingQuoteRequest $request): array
    {
        $this->guardAgainstProduction();

        $distanceKm = max(1.0, $request->distanceKm);
        $weightKg = max(1, (int) ceil($request->chargeableWeightGrams / 1000));
        $extraKg = max(0, $weightKg - 1);

        $rates = [];

        if ($distanceKm <= 40.0) {
            $gosendSameDayPrice = $this->roundToThousand(10000 + ($distanceKm * 1200) + ($extraKg * 2000));
            $gosendInstantPrice = $this->roundToThousand(14000 + ($distanceKm * 2400) + ($extraKg * 2500));

            $rates[] = new ShippingRateData(
                id: 'gosend:sameday',
                provider: $this->key(),
                courierCode: 'gosend',
                serviceCode: 'sameday',
                name: 'GoSend Kirim Hari yang Sama',
                courier: 'GoSend (Kirim Hari yang Sama)',
                estimate: 'Tiba hari ini (3–6 jam)',
                price: $gosendSameDayPrice,
                description: sprintf('Estimasi jarak %.1f km • Berat %d kg', $distanceKm, $weightKg),
                distanceKm: $request->distanceKm,
                isSimulated: true,
            );

            $rates[] = new ShippingRateData(
                id: 'gosend:instant',
                provider: $this->key(),
                courierCode: 'gosend',
                serviceCode: 'instant',
                name: 'GoSend Instan',
                courier: 'GoSend (Instan)',
                estimate: 'Tiba dalam 1–2 jam',
                price: $gosendInstantPrice,
                description: sprintf('Pengantaran langsung %.1f km • Berat %d kg', $distanceKm, $weightKg),
                distanceKm: $request->distanceKm,
                isSimulated: true,
            );
        }

        $paxelSameDayPrice = $this->roundToThousand(12000 + ($distanceKm * 900) + ($extraKg * 3000));
        $paxelFrozenPrice = $this->roundToThousand(16000 + ($distanceKm * 1000) + ($extraKg * 3500));
        $jneRegPrice = $this->roundToThousand(9000 + ($extraKg * 8000) + ($distanceKm > 30 ? 4000 : 0));

        $rates[] = new ShippingRateData(
            id: 'paxel:sameday',
            provider: $this->key(),
            courierCode: 'paxel',
            serviceCode: 'sameday',
            name: 'Paxel Kirim Hari yang Sama',
            courier: 'Paxel (Kirim Hari yang Sama)',
            estimate: 'Tiba hari ini (4–8 jam)',
            price: $paxelSameDayPrice,
            description: sprintf('Penanganan makanan segar • %.1f km • %d kg', $distanceKm, $weightKg),
            distanceKm: $request->distanceKm,
            isSimulated: true,
        );

        $rates[] = new ShippingRateData(
            id: 'paxel:frozen',
            provider: $this->key(),
            courierCode: 'paxel',
            serviceCode: 'frozen',
            name: 'Paxel Pengiriman Dingin',
            courier: 'Paxel (Pengiriman Dingin)',
            estimate: 'Tiba hari ini dengan chiller',
            price: $paxelFrozenPrice,
            description: sprintf('Menjaga suhu beku makanan • %.1f km • %d kg', $distanceKm, $weightKg),
            distanceKm: $request->distanceKm,
            isSimulated: true,
        );

        $rates[] = new ShippingRateData(
            id: 'jne:reg',
            provider: $this->key(),
            courierCode: 'jne',
            serviceCode: 'reg',
            name: 'JNE Reguler',
            courier: 'JNE (Reguler)',
            estimate: '1–2 hari kerja',
            price: $jneRegPrice,
            description: sprintf('Pengiriman reguler seluruh wilayah • Berat %d kg', $weightKg),
            distanceKm: $request->distanceKm,
            isSimulated: true,
        );

        usort($rates, static fn (ShippingRateData $a, ShippingRateData $b): int => $a->price <=> $b->price);

        return $rates;
    }

    public function createBooking(ShippingBookingPayload $payload): ShippingBookingResult
    {
        $this->guardAgainstProduction();

        $codePrefix = strtoupper($payload->courierCode);
        $suffix = strtoupper(Str::random(8));
        $bookingId = "MOCK-{$codePrefix}-{$payload->orderId}-{$suffix}";
        $trackingNumber = "KSM{$codePrefix}".str_pad((string) $payload->orderId, 5, '0', STR_PAD_LEFT).substr($suffix, 0, 4);
        $trackingUrl = "https://tracking.kossuma.local/live/{$trackingNumber}";

        return new ShippingBookingResult(
            provider: $this->key(),
            bookingId: $bookingId,
            trackingNumber: $trackingNumber,
            trackingUrl: $trackingUrl,
            courierName: "{$codePrefix} (".strtoupper($payload->serviceCode).')',
            status: 'booked',
            rawPayload: [
                'simulated' => true,
                'order_number' => $payload->orderNumber,
                'booking_id' => $bookingId,
                'tracking_number' => $trackingNumber,
            ],
        );
    }

    public function cancelBooking(string $bookingId): bool
    {
        $this->guardAgainstProduction();

        return trim($bookingId) !== '';
    }

    public function fetchTrackingStatus(string $bookingId, ?string $trackingNumber = null): ?NormalizedShippingEvent
    {
        $this->guardAgainstProduction();

        return new NormalizedShippingEvent(
            provider: $this->key(),
            bookingId: $bookingId,
            trackingNumber: $trackingNumber,
            externalStatus: 'in_transit',
            status: ShippingEventStatus::InTransit,
            title: ShippingEventStatus::InTransit->label(),
            description: ShippingEventStatus::InTransit->defaultDescription(),
            location: 'Kota Bogor',
            trackingUrl: $trackingNumber !== null ? "https://tracking.kossuma.local/live/{$trackingNumber}" : null,
            occurredAt: now(),
            rawPayload: ['simulated' => true],
        );
    }

    public function verifyWebhookSignature(Request $request, string $rawBody): bool
    {
        if (app()->isProduction()) {
            return false;
        }

        $secret = trim((string) config('shipping.drivers.mock.webhook_secret', 'mock-shipping-secret'));
        $provided = trim((string) ($request->header('X-Webhook-Signature') ?? ''));

        if ($secret === '' || $provided === '') {
            return false;
        }

        return hash_equals(hash_hmac('sha256', $rawBody, $secret), $provided);
    }

    public function parseWebhook(array $payload): NormalizedShippingEvent
    {
        $externalStatus = strtolower(trim((string) ($payload['status'] ?? 'in_transit')));
        $status = ShippingEventStatus::tryFrom($externalStatus) ?? ShippingEventStatus::InTransit;
        $bookingId = is_string($payload['booking_id'] ?? null) ? trim($payload['booking_id']) : null;
        $trackingNumber = is_string($payload['tracking_number'] ?? null) ? trim($payload['tracking_number']) : null;
        $trackingUrl = is_string($payload['tracking_url'] ?? null) && trim($payload['tracking_url']) !== ''
            ? trim($payload['tracking_url'])
            : null;
        $location = is_string($payload['location'] ?? null) && trim($payload['location']) !== ''
            ? trim($payload['location'])
            : 'Kota Bogor';
        $title = is_string($payload['title'] ?? null) && trim($payload['title']) !== ''
            ? trim($payload['title'])
            : $status->label();
        $description = is_string($payload['description'] ?? null) && trim($payload['description']) !== ''
            ? trim($payload['description'])
            : $status->defaultDescription();
        $occurredAt = is_string($payload['occurred_at'] ?? null) && trim($payload['occurred_at']) !== ''
            ? Carbon::parse($payload['occurred_at'])
            : now();

        return new NormalizedShippingEvent(
            provider: $this->key(),
            bookingId: $bookingId,
            trackingNumber: $trackingNumber,
            externalStatus: $externalStatus,
            status: $status,
            title: $title,
            description: $description,
            location: $location,
            trackingUrl: $trackingUrl,
            occurredAt: $occurredAt,
            rawPayload: $payload,
        );
    }

    private function guardAgainstProduction(): void
    {
        if (app()->isProduction()) {
            throw new ShippingGatewayException(
                'Simulasi kurir lokal tidak dapat digunakan pada lingkungan produksi.',
                503,
                $this->key(),
            );
        }
    }

    private function roundToThousand(float $amount): int
    {
        return max(5000, (int) (ceil($amount / 1000) * 1000));
    }
}
