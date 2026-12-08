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
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

class KiriminAjaGateway implements ShippingGatewayInterface
{
    private const int ADDRESS_CACHE_TTL_SECONDS = 86400;

    public function key(): string
    {
        return 'kiriminaja';
    }

    public function label(): string
    {
        return (string) config('shipping.drivers.kiriminaja.label', 'KiriminAja');
    }

    public function isConfigured(): bool
    {
        return $this->apiKey() !== '';
    }

    public function isSimulated(): bool
    {
        return false;
    }

    public function getRates(ShippingQuoteRequest $request): array
    {
        if (! $this->isConfigured()) {
            throw new ShippingGatewayException(
                'Kredensial API KiriminAja belum dikonfigurasi.',
                503,
                $this->key(),
            );
        }

        $originId = $this->resolveSubdistrictId(
            $request->origin['districtName'],
            $request->origin['cityName'],
            $request->origin['postalCode'],
        );
        $destinationId = $this->resolveSubdistrictId(
            $request->destination['districtName'],
            $request->destination['cityName'],
            $request->destination['postalCode'],
        );

        if ($originId === null || $destinationId === null) {
            return [];
        }

        $couriers = $this->enabledCouriers();

        try {
            $response = Http::withToken($this->apiKey())
                ->acceptJson()
                ->connectTimeout($this->connectTimeout())
                ->timeout($this->timeout())
                ->post($this->baseUrl().'/api/mitra/v6.1/shipping_price', [
                    'origin' => $originId,
                    'destination' => $destinationId,
                    'weight' => max(100, $request->chargeableWeightGrams),
                    'item_value' => max(1000, $request->itemValue),
                    'length' => $request->lengthCm,
                    'width' => $request->widthCm,
                    'height' => $request->heightCm,
                    'courier' => $couriers,
                ]);
        } catch (ConnectionException $exception) {
            throw new ShippingGatewayException(
                'Gagal terhubung ke layanan tarif KiriminAja: '.$exception->getMessage(),
                503,
                $this->key(),
            );
        }

        if (! $response->successful()) {
            throw new ShippingGatewayException(
                'Layanan tarif KiriminAja mengembalikan status HTTP '.$response->status().'.',
                $response->status(),
                $this->key(),
            );
        }

        $body = $response->json();

        if (! is_array($body)) {
            return [];
        }

        $rows = $body['results'] ?? $body['data'] ?? [];

        if (! is_array($rows)) {
            return [];
        }

        $rates = [];

        foreach ($rows as $row) {
            if (! is_array($row)) {
                continue;
            }

            $courierCode = strtolower(trim((string) ($row['service'] ?? $row['courier'] ?? $row['courier_code'] ?? '')));
            $serviceCode = strtolower(trim((string) ($row['service_type'] ?? $row['service_code'] ?? $row['code'] ?? 'reg')));
            $costRaw = $row['cost'] ?? $row['price'] ?? null;

            if ($courierCode === '' || ! is_numeric($costRaw)) {
                continue;
            }

            $price = max(0, (int) round((float) $costRaw));
            $courierName = trim((string) ($row['service_name'] ?? $row['courier_name'] ?? strtoupper($courierCode)));
            $etd = trim((string) ($row['etd'] ?? $row['estimate'] ?? '1–2 hari'));
            $normalizedService = preg_replace('/[^a-z0-9_-]/', '_', $serviceCode) ?: 'reg';
            $rateId = "{$courierCode}:{$normalizedService}";

            $rates[] = new ShippingRateData(
                id: $rateId,
                provider: $this->key(),
                courierCode: $courierCode,
                serviceCode: $normalizedService,
                name: $courierName,
                courier: $courierName,
                estimate: $this->formatEstimate($etd),
                price: $price,
                description: "Pengiriman via {$courierName} ({$this->formatEstimate($etd)})",
                distanceKm: $request->distanceKm,
                isSimulated: false,
            );
        }

        usort($rates, static fn (ShippingRateData $a, ShippingRateData $b): int => $a->price <=> $b->price);

        return $rates;
    }

    public function createBooking(ShippingBookingPayload $payload): ShippingBookingResult
    {
        if (! $this->isConfigured()) {
            throw new ShippingGatewayException(
                'Kredensial API KiriminAja belum dikonfigurasi.',
                503,
                $this->key(),
            );
        }

        $originId = $this->resolveSubdistrictId(
            $payload->origin['districtName'],
            $payload->origin['cityName'],
            $payload->origin['postalCode'],
        );
        $destinationId = $this->resolveSubdistrictId(
            $payload->destination['districtName'],
            $payload->destination['cityName'],
            $payload->destination['postalCode'],
        );

        if ($originId === null || $destinationId === null) {
            throw new ShippingGatewayException(
                'Wilayah kecamatan asal atau tujuan tidak ditemukan di layanan KiriminAja.',
                422,
                $this->key(),
            );
        }

        try {
            $response = Http::withToken($this->apiKey())
                ->acceptJson()
                ->connectTimeout($this->connectTimeout())
                ->timeout($this->timeout())
                ->post($this->baseUrl().'/api/mitra/v6.1/order', [
                    'order_id' => $payload->orderNumber,
                    'origin_district' => $originId,
                    'destination_district' => $destinationId,
                    'weight' => max(100, $payload->weightGrams),
                    'length' => $payload->lengthCm,
                    'width' => $payload->widthCm,
                    'height' => $payload->heightCm,
                    'item_value' => max(1000, $payload->itemValue),
                    'courier' => $payload->courierCode,
                    'service' => $payload->serviceCode,
                    'shipper_name' => $payload->origin['name'],
                    'shipper_phone' => $payload->origin['phone'],
                    'shipper_address' => $payload->origin['fullAddress'],
                    'receiver_name' => $payload->destination['name'],
                    'receiver_phone' => $payload->destination['phone'],
                    'receiver_address' => $payload->destination['fullAddress'],
                    'receiver_note' => $payload->destination['courierNote'],
                    'payment_type' => $payload->isCod ? 'cod' : 'non_cod',
                    'cod_value' => $payload->isCod ? $payload->codAmount : 0,
                ]);
        } catch (ConnectionException $exception) {
            throw new ShippingGatewayException(
                'Gagal menghubungi KiriminAja saat memesan kurir: '.$exception->getMessage(),
                503,
                $this->key(),
            );
        }

        if (! $response->successful()) {
            throw new ShippingGatewayException(
                'KiriminAja menolak permintaan penjemputan kurir (HTTP '.$response->status().').',
                $response->status(),
                $this->key(),
            );
        }

        $body = $response->json();

        if (! is_array($body)) {
            throw new ShippingGatewayException(
                'Respons pemesanan kurir KiriminAja tidak valid.',
                502,
                $this->key(),
            );
        }

        $data = is_array($body['data'] ?? null)
            ? $body['data']
            : (is_array($body['result'] ?? null) ? $body['result'] : $body);

        $bookingId = trim((string) ($data['order_id'] ?? $data['booking_id'] ?? $payload->orderNumber));
        $trackingNumber = trim((string) ($data['awb'] ?? $data['waybill'] ?? $data['tracking_number'] ?? $bookingId));
        $trackingUrlRaw = $data['tracking_url'] ?? $data['share_link'] ?? null;
        $trackingUrl = is_string($trackingUrlRaw) && trim($trackingUrlRaw) !== '' ? trim($trackingUrlRaw) : null;
        $courierName = trim((string) ($data['courier_name'] ?? strtoupper($payload->courierCode)));

        return new ShippingBookingResult(
            provider: $this->key(),
            bookingId: $bookingId,
            trackingNumber: $trackingNumber,
            trackingUrl: $trackingUrl,
            courierName: $courierName,
            status: (string) ($data['status'] ?? 'booked'),
            rawPayload: $body,
        );
    }

    public function cancelBooking(string $bookingId): bool
    {
        if (! $this->isConfigured() || trim($bookingId) === '') {
            return false;
        }

        try {
            $response = Http::withToken($this->apiKey())
                ->acceptJson()
                ->connectTimeout($this->connectTimeout())
                ->timeout($this->timeout())
                ->post($this->baseUrl().'/api/mitra/v6.1/order/cancel', [
                    'awb' => $bookingId,
                    'order_id' => $bookingId,
                ]);

            return $response->successful();
        } catch (ConnectionException) {
            return false;
        }
    }

    public function fetchTrackingStatus(string $bookingId, ?string $trackingNumber = null): ?NormalizedShippingEvent
    {
        if (! $this->isConfigured()) {
            return null;
        }

        try {
            $response = Http::withToken($this->apiKey())
                ->acceptJson()
                ->connectTimeout($this->connectTimeout())
                ->timeout($this->timeout())
                ->post($this->baseUrl().'/api/mitra/tracking', [
                    'order_id' => $bookingId,
                    'awb' => $trackingNumber ?? $bookingId,
                ]);
        } catch (ConnectionException) {
            return null;
        }

        if (! $response->successful()) {
            return null;
        }

        $payload = $response->json();

        if (! is_array($payload)) {
            return null;
        }

        return $this->parseWebhook($payload);
    }

    public function verifyWebhookSignature(Request $request, string $rawBody): bool
    {
        $secret = trim((string) config('shipping.drivers.kiriminaja.webhook_secret', ''));

        if ($secret === '') {
            return false;
        }

        $provided = trim((string) (
            $request->header('X-KiriminAja-Signature')
            ?? $request->header('X-Webhook-Signature')
            ?? ''
        ));

        if ($provided === '') {
            return false;
        }

        $expected = hash_hmac('sha256', $rawBody, $secret);

        return hash_equals($expected, $provided);
    }

    public function parseWebhook(array $payload): NormalizedShippingEvent
    {
        $data = is_array($payload['data'] ?? null) ? $payload['data'] : $payload;

        $externalStatus = strtolower(trim((string) ($data['status'] ?? $payload['status'] ?? 'in_transit')));
        $status = $this->mapExternalStatus($externalStatus);
        $bookingId = $this->nullableString($data['order_id'] ?? $data['booking_id'] ?? $payload['order_id'] ?? null);
        $trackingNumber = $this->nullableString($data['awb'] ?? $data['waybill'] ?? $data['tracking_number'] ?? $payload['awb'] ?? null);
        $trackingUrl = $this->nullableString($data['tracking_url'] ?? $data['share_link'] ?? null);
        $location = trim((string) ($data['location'] ?? $data['city'] ?? 'Mitra Ekspedisi KiriminAja'));
        $description = trim((string) ($data['description'] ?? $data['note'] ?? $status->defaultDescription()));
        $title = trim((string) ($data['title'] ?? $status->label()));

        $occurredAtRaw = $data['updated_at'] ?? $data['occurred_at'] ?? null;
        $occurredAt = is_string($occurredAtRaw) && trim($occurredAtRaw) !== ''
            ? Carbon::parse($occurredAtRaw)
            : now();

        return new NormalizedShippingEvent(
            provider: $this->key(),
            bookingId: $bookingId,
            trackingNumber: $trackingNumber,
            externalStatus: $externalStatus,
            status: $status,
            title: $title !== '' ? $title : $status->label(),
            description: $description !== '' ? $description : $status->defaultDescription(),
            location: $location !== '' ? $location : 'Mitra Ekspedisi KiriminAja',
            trackingUrl: $trackingUrl,
            occurredAt: $occurredAt,
            rawPayload: $payload,
        );
    }

    private function resolveSubdistrictId(string $districtName, string $cityName, string $postalCode): ?int
    {
        $cacheKey = 'kiriminaja:subdistrict:'.sha1(strtolower(trim("{$districtName}|{$cityName}|{$postalCode}")));

        /** @var int|null $cached */
        $cached = Cache::remember($cacheKey, self::ADDRESS_CACHE_TTL_SECONDS, function () use ($districtName, $cityName, $postalCode): ?int {
            $queries = array_values(array_unique(array_filter([
                trim($districtName),
                trim($postalCode),
                trim($cityName),
            ], static fn (string $value): bool => mb_strlen($value) >= 3)));

            foreach ($queries as $search) {
                try {
                    $response = Http::withToken($this->apiKey())
                        ->acceptJson()
                        ->connectTimeout($this->connectTimeout())
                        ->timeout($this->timeout())
                        ->get($this->baseUrl().'/api/mitra/v6.1/addresses', [
                            'search' => $search,
                        ]);
                } catch (ConnectionException) {
                    continue;
                }

                if (! $response->successful()) {
                    continue;
                }

                $payload = $response->json();
                $rows = is_array($payload) ? ($payload['data'] ?? $payload['results'] ?? []) : [];

                if (! is_array($rows) || $rows === []) {
                    continue;
                }

                $bestId = $this->matchBestSubdistrictRow($rows, $districtName, $postalCode);

                if ($bestId !== null) {
                    return $bestId;
                }
            }

            return null;
        });

        return $cached;
    }

    /**
     * @param  array<int, mixed>  $rows
     */
    private function matchBestSubdistrictRow(array $rows, string $districtName, string $postalCode): ?int
    {
        $normalizedDistrict = strtolower(trim($districtName));
        $normalizedPostal = trim($postalCode);
        $fallbackId = null;

        foreach ($rows as $row) {
            if (! is_array($row)) {
                continue;
            }

            $id = $row['id'] ?? $row['subdistrict_id'] ?? $row['kecamatan_id'] ?? null;

            if (! is_numeric($id)) {
                continue;
            }

            $numericId = (int) $id;
            $fallbackId ??= $numericId;

            $rowPostal = trim((string) ($row['postal_code'] ?? $row['zip_code'] ?? ''));
            $rowText = strtolower(trim((string) ($row['full_address'] ?? $row['subdistrict_name'] ?? $row['name'] ?? '')));

            if ($normalizedPostal !== '' && $rowPostal === $normalizedPostal) {
                return $numericId;
            }

            if ($normalizedDistrict !== '' && str_contains($rowText, $normalizedDistrict)) {
                return $numericId;
            }
        }

        return $fallbackId;
    }

    private function mapExternalStatus(string $externalStatus): ShippingEventStatus
    {
        return match (true) {
            in_array($externalStatus, ['delivered', 'finished', 'completed', 'done'], true) => ShippingEventStatus::Delivered,
            in_array($externalStatus, ['cancelled', 'canceled', 'void', 'returned', 'failed'], true) => ShippingEventStatus::Cancelled,
            in_array($externalStatus, ['picked_up', 'pickedup', 'on_delivery', 'shipping'], true) => ShippingEventStatus::PickedUp,
            in_array($externalStatus, ['driver_assigned', 'assigned', 'finding_driver', 'on_pickup'], true) => ShippingEventStatus::DriverAssigned,
            in_array($externalStatus, ['booked', 'created', 'ready_to_ship'], true) => ShippingEventStatus::Booked,
            default => ShippingEventStatus::InTransit,
        };
    }

    private function formatEstimate(string $etd): string
    {
        $clean = trim($etd);

        if ($clean === '') {
            return '1–2 hari';
        }

        if (preg_match('/^\d+(-\d+)?$/', $clean) === 1) {
            return "{$clean} hari";
        }

        return $clean;
    }

    private function apiKey(): string
    {
        return trim((string) config('shipping.drivers.kiriminaja.api_key', ''));
    }

    private function baseUrl(): string
    {
        return rtrim(trim((string) config('shipping.drivers.kiriminaja.base_url', 'https://tdev.kiriminaja.com')), '/');
    }

    /**
     * @return list<string>
     */
    private function enabledCouriers(): array
    {
        $configured = config('shipping.drivers.kiriminaja.enabled_couriers', ['gosend', 'paxel', 'jne', 'jnt', 'sicepat']);

        if (! is_array($configured) || $configured === []) {
            return ['gosend', 'paxel', 'jne', 'jnt', 'sicepat'];
        }

        return array_values(array_filter(
            array_map(static fn ($item): string => strtolower(trim((string) $item)), $configured),
            static fn (string $item): bool => $item !== '',
        ));
    }

    private function connectTimeout(): int
    {
        return max(3, (int) config('shipping.drivers.kiriminaja.connect_timeout', 8));
    }

    private function timeout(): int
    {
        return max(5, (int) config('shipping.drivers.kiriminaja.timeout', 20));
    }

    private function nullableString(mixed $value): ?string
    {
        if (! is_string($value) && ! is_numeric($value)) {
            return null;
        }

        $trimmed = trim((string) $value);

        return $trimmed !== '' ? $trimmed : null;
    }
}
