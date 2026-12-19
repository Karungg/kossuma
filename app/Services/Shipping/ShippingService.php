<?php

namespace App\Services\Shipping;

use App\Contracts\OfficeSetting\OfficeSettingServiceInterface;
use App\Contracts\Promotion\PricingEngineServiceInterface;
use App\Contracts\Shipping\ShippingGatewayInterface;
use App\Contracts\Shipping\ShippingServiceInterface;
use App\Enums\Order\OrderStatus;
use App\Enums\Shipping\ShippingEventStatus;
use App\Exceptions\Shipping\ShippingGatewayException;
use App\Models\Cart\CartItem;
use App\Models\OfficeSetting\OfficeSetting;
use App\Models\Order\Order;
use App\Models\Order\OrderItem;
use App\Models\Order\OrderStatusHistory;
use App\Models\Product\Product;
use App\Models\Shipping\ShippingWebhookLog;
use App\Models\User;
use App\Models\UserAddress;
use App\Services\Shipping\DTO\NormalizedShippingEvent;
use App\Services\Shipping\DTO\ShippingBookingPayload;
use App\Services\Shipping\DTO\ShippingBookingResult;
use App\Services\Shipping\DTO\ShippingQuoteRequest;
use App\Services\Shipping\DTO\ShippingRateData;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Throwable;

class ShippingService implements ShippingServiceInterface
{
    public const string PICKUP_METHOD_ID = 'pickup:store';

    public function __construct(
        public readonly ShippingGatewayManager $gatewayManager,
        public readonly OfficeSettingServiceInterface $officeSettingService,
        public readonly PricingEngineServiceInterface $pricingEngine,
    ) {}

    public function getCheckoutShippingOptions(?User $user, ?UserAddress $address, iterable $cartItems): array
    {
        $office = $this->officeSettingService->get();
        $pickupRate = $this->buildPickupRate($office);
        $validItems = $this->collectValidCartItems($cartItems);

        $gatewayRates = [];

        if ($address instanceof UserAddress && $validItems !== []) {
            $gatewayRates = $this->resolveGatewayRatesSafely($office, $address, $validItems);
        }

        return array_map(
            static fn (ShippingRateData $rate): array => $rate->toArray(),
            [...$gatewayRates, $pickupRate],
        );
    }

    public function resolveRateForCheckout(
        User $user,
        ?UserAddress $address,
        iterable $cartItems,
        string $shippingMethodId,
    ): ShippingRateData {
        $normalizedId = strtolower(trim($shippingMethodId));
        $office = $this->officeSettingService->get();

        if ($normalizedId === self::PICKUP_METHOD_ID) {
            return $this->buildPickupRate($office);
        }

        if (! $address instanceof UserAddress) {
            throw ValidationException::withMessages([
                'user_address_id' => 'Silakan pilih alamat pengiriman terlebih dahulu.',
            ]);
        }

        $validItems = $this->collectValidCartItems($cartItems);

        if ($validItems === []) {
            throw ValidationException::withMessages([
                'shipping_method' => 'Keranjang belanja kosong sehingga tarif pengiriman tidak dapat dihitung.',
            ]);
        }

        $gatewayRates = $this->resolveGatewayRatesSafely($office, $address, $validItems);

        foreach ($gatewayRates as $rate) {
            if ($rate->id === $normalizedId) {
                return $rate;
            }
        }

        throw ValidationException::withMessages([
            'shipping_method' => 'Layanan pengiriman yang dipilih tidak tersedia untuk alamat tujuan ini. Silakan pilih layanan lainnya.',
        ]);
    }

    public function bookCourierForOrder(Order $order): ShippingBookingResult
    {
        if (strtolower(trim($order->shipping_method)) === self::PICKUP_METHOD_ID) {
            throw ValidationException::withMessages([
                'order' => 'Pesanan Ambil Sendiri di Koperasi tidak memerlukan pemanggilan kurir.',
            ]);
        }

        if (is_string($order->shipping_booking_id) && trim($order->shipping_booking_id) !== '') {
            throw ValidationException::withMessages([
                'order' => 'Kurir sudah dipesan untuk pesanan ini.',
            ]);
        }

        [$courierCode, $serviceCode] = $this->resolveOrderCourierAndService($order);

        if ($courierCode === '' || $serviceCode === '') {
            throw ValidationException::withMessages([
                'order' => 'Kode kurir atau layanan pengiriman pesanan tidak valid.',
            ]);
        }

        $order->loadMissing(['items.product']);

        $office = $this->officeSettingService->get();
        $snapshot = $order->shipping_address_snapshot;

        $actualWeight = 0;
        $volumetricWeight = 0;
        $maxLength = 15;
        $maxWidth = 15;
        $maxHeight = 10;
        $itemsPayload = [];

        /** @var OrderItem $item */
        foreach ($order->items as $item) {
            $product = $item->product;
            $unitWeight = $product instanceof Product && $product->weight_grams > 0 ? $product->weight_grams : 250;
            $length = $product instanceof Product && $product->length_cm > 0 ? $product->length_cm : 15;
            $width = $product instanceof Product && $product->width_cm > 0 ? $product->width_cm : 15;
            $height = $product instanceof Product && $product->height_cm > 0 ? $product->height_cm : 10;

            $quantity = max(1, $item->quantity);
            $actualWeight += $unitWeight * $quantity;
            $volumetricWeight += (int) ceil(($length * $width * $height) / 6) * $quantity;

            $maxLength = max($maxLength, $length);
            $maxWidth = max($maxWidth, $width);
            $maxHeight = max($maxHeight, $height);

            $itemsPayload[] = [
                'name' => $item->product_name,
                'quantity' => $quantity,
                'price' => $item->price,
                'weightGrams' => $unitWeight,
            ];
        }

        $chargeableWeight = max(100, $actualWeight, $volumetricWeight);

        $payload = new ShippingBookingPayload(
            orderId: $order->id,
            orderNumber: $order->order_number,
            courierCode: $courierCode,
            serviceCode: $serviceCode,
            origin: $this->formatOfficeOrigin($office),
            destination: [
                'name' => (string) ($snapshot['recipientName'] ?? $snapshot['recipient_name'] ?? 'Pelanggan Kossuma'),
                'phone' => (string) ($snapshot['phone'] ?? $office->phone),
                'provinceName' => (string) ($snapshot['provinceName'] ?? $snapshot['province_name'] ?? $office->province_name),
                'cityName' => (string) ($snapshot['city'] ?? $snapshot['city_name'] ?? $office->city_name),
                'districtName' => (string) ($snapshot['district'] ?? $snapshot['district_name'] ?? $office->district_name),
                'postalCode' => (string) ($snapshot['postalCode'] ?? $snapshot['postal_code'] ?? $office->postal_code),
                'fullAddress' => (string) ($snapshot['fullAddress'] ?? $snapshot['full_address'] ?? ''),
                'courierNote' => (string) ($snapshot['courierNote'] ?? $snapshot['courier_notes'] ?? $order->customer_note ?? ''),
                'latitude' => is_numeric($snapshot['latitude'] ?? null) ? (float) $snapshot['latitude'] : $office->latitude,
                'longitude' => is_numeric($snapshot['longitude'] ?? null) ? (float) $snapshot['longitude'] : $office->longitude,
            ],
            weightGrams: $chargeableWeight,
            lengthCm: $maxLength,
            widthCm: $maxWidth,
            heightCm: $maxHeight,
            itemValue: max(1000, $order->subtotal),
            isCod: false,
            codAmount: 0,
            items: $itemsPayload,
        );

        try {
            $gateway = $this->gatewayManager->resolveForOrder($order);

            return $gateway->createBooking($payload);
        } catch (ShippingGatewayException $exception) {
            Log::warning('Gagal memanggil kurir melalui shipping gateway.', [
                'order_id' => $order->id,
                'provider' => $exception->provider,
                'message' => $exception->getMessage(),
            ]);

            throw ValidationException::withMessages([
                'order' => $exception->getMessage(),
            ]);
        }
    }

    public function cancelCourierBookingIfPresent(Order $order): bool
    {
        if (! is_string($order->shipping_booking_id) || trim($order->shipping_booking_id) === '') {
            return false;
        }

        if ($order->shipping_provider === 'pickup') {
            return false;
        }

        try {
            $gateway = $this->gatewayManager->resolveForOrder($order);

            return $gateway->cancelBooking($order->shipping_booking_id);
        } catch (Throwable $exception) {
            Log::warning('Gagal membatalkan booking kurir di gateway.', [
                'order_id' => $order->id,
                'booking_id' => $order->shipping_booking_id,
                'message' => $exception->getMessage(),
            ]);

            return false;
        }
    }

    public function handleGatewayWebhook(string $provider, Request $request): array
    {
        $normalizedProvider = strtolower(trim($provider));

        if (! $this->gatewayManager->hasDriver($normalizedProvider)) {
            return [
                'http_status' => 404,
                'result' => 'unknown_provider',
                'message' => 'Provider pengiriman tidak dikenali.',
            ];
        }

        $rawBody = $request->getContent();
        $jsonPayload = $request->json()->all();
        /** @var array<string, mixed> $payload */
        $payload = $jsonPayload !== [] ? $jsonPayload : $request->all();

        try {
            $gateway = $this->gatewayManager->driver($normalizedProvider);
        } catch (ShippingGatewayException $exception) {
            return [
                'http_status' => $exception->statusCode,
                'result' => 'gateway_unavailable',
                'message' => $exception->getMessage(),
            ];
        }

        if (! $gateway->verifyWebhookSignature($request, $rawBody)) {
            ShippingWebhookLog::query()->create([
                'provider' => $normalizedProvider,
                'booking_id' => $this->extractNullableString($payload, ['booking_id', 'order_id']),
                'tracking_number' => $this->extractNullableString($payload, ['tracking_number', 'awb']),
                'event_status' => $this->extractNullableString($payload, ['status']),
                'signature_valid' => false,
                'processing_result' => 'invalid_signature',
                'payload' => $payload,
                'received_at' => now(),
            ]);

            return [
                'http_status' => 403,
                'result' => 'invalid_signature',
                'message' => 'Tanda tangan webhook pengiriman tidak valid.',
            ];
        }

        $event = $gateway->parseWebhook($payload);

        return DB::transaction(function () use ($normalizedProvider, $payload, $event): array {
            $order = $this->findLockedOrderForEvent($event);

            if (! $order instanceof Order) {
                $this->recordWebhookLog($normalizedProvider, $event, $payload, 'order_not_found');

                return [
                    'http_status' => 200,
                    'result' => 'order_not_found',
                    'message' => 'Pesanan tidak ditemukan untuk webhook ini.',
                ];
            }

            if (in_array($order->status, [OrderStatus::Completed, OrderStatus::Cancelled], true)) {
                $this->recordWebhookLog($normalizedProvider, $event, $payload, 'ignored_terminal_status');

                return [
                    'http_status' => 200,
                    'result' => 'ignored_terminal_status',
                    'message' => 'Status pesanan sudah final sehingga pembaruan kurir diabaikan.',
                ];
            }

            $location = $event->location !== '' ? $event->location : null;
            $duplicateExists = OrderStatusHistory::query()
                ->where('order_id', $order->id)
                ->where('actor_type', 'courier')
                ->where('title', $event->title)
                ->where('description', $event->description)
                ->where(function ($query) use ($location): void {
                    if ($location === null) {
                        $query->whereNull('location');
                    } else {
                        $query->where('location', $location);
                    }
                })
                ->exists();

            if ($duplicateExists) {
                $this->recordWebhookLog($normalizedProvider, $event, $payload, 'ignored_duplicate');

                return [
                    'http_status' => 200,
                    'result' => 'ignored_duplicate',
                    'message' => 'Notifikasi pelacakan sudah pernah diproses sebelumnya.',
                ];
            }

            if ($event->trackingNumber !== null && $event->trackingNumber !== '') {
                $order->tracking_number = $event->trackingNumber;
            }

            if ($event->trackingUrl !== null && $event->trackingUrl !== '') {
                $order->tracking_url = $event->trackingUrl;
            }

            if (
                $order->status === OrderStatus::Processing
                && in_array($event->status, [
                    ShippingEventStatus::Booked,
                    ShippingEventStatus::DriverAssigned,
                    ShippingEventStatus::PickedUp,
                    ShippingEventStatus::InTransit,
                    ShippingEventStatus::Delivered,
                ], true)
            ) {
                $order->status = OrderStatus::Shipped;
                $order->shipped_at ??= $event->occurredAt;
            }

            $order->save();

            OrderStatusHistory::query()->create([
                'order_id' => $order->id,
                'status' => $order->status->value,
                'title' => $event->title,
                'description' => $event->description,
                'location' => $location,
                'actor_type' => 'courier',
                'actor_id' => null,
                'occurred_at' => $event->occurredAt,
            ]);

            $this->recordWebhookLog($normalizedProvider, $event, $payload, 'processed');

            return [
                'http_status' => 200,
                'result' => 'processed',
                'message' => 'Pembaruan status pengiriman berhasil dicatat.',
            ];
        });
    }

    public function buildPickupRate(OfficeSetting $office): ShippingRateData
    {
        $estimate = is_string($office->operating_hours) && trim($office->operating_hours) !== ''
            ? trim($office->operating_hours)
            : 'Siap diambil hari ini';

        $addressParts = array_values(array_filter([
            trim($office->full_address),
            trim($office->district_name),
            trim($office->city_name),
        ], static fn (string $part): bool => $part !== ''));

        $description = $addressParts !== []
            ? implode(', ', $addressParts)
            : 'Ambil pesanan langsung di kantor koperasi Kossuma.';

        return new ShippingRateData(
            id: self::PICKUP_METHOD_ID,
            provider: 'pickup',
            courierCode: 'pickup',
            serviceCode: 'store',
            name: 'Ambil Sendiri di Koperasi',
            courier: 'Ambil Sendiri di Koperasi',
            estimate: $estimate,
            price: 0,
            description: $description,
            distanceKm: 0.0,
            isSimulated: false,
        );
    }

    public function calculateHaversineKm(
        float $lat1,
        float $lng1,
        float $lat2,
        float $lng2,
    ): float {
        $earthRadiusKm = 6371.0;

        $latDelta = deg2rad($lat2 - $lat1);
        $lngDelta = deg2rad($lng2 - $lng1);

        $a = sin($latDelta / 2) * sin($latDelta / 2)
            + cos(deg2rad($lat1)) * cos(deg2rad($lat2))
            * sin($lngDelta / 2) * sin($lngDelta / 2);

        $c = 2 * atan2(sqrt($a), sqrt(max(0.0, 1 - $a)));

        return round($earthRadiusKm * $c, 1);
    }

    /**
     * @param  list<CartItem>  $cartItems
     * @return list<ShippingRateData>
     */
    private function resolveGatewayRatesSafely(
        OfficeSetting $office,
        UserAddress $address,
        array $cartItems,
    ): array {
        try {
            $gateway = $this->gatewayManager->driver();

            if (! $gateway->isConfigured()) {
                return [];
            }

            $quoteRequest = $this->buildQuoteRequest($office, $address, $cartItems);

            return $this->fetchCachedGatewayRates($gateway, $quoteRequest);
        } catch (Throwable $exception) {
            Log::warning('Gagal mengambil tarif ekspedisi dari shipping gateway.', [
                'address_id' => $address->id,
                'message' => $exception->getMessage(),
            ]);

            return [];
        }
    }

    /**
     * @return list<ShippingRateData>
     */
    private function fetchCachedGatewayRates(
        ShippingGatewayInterface $gateway,
        ShippingQuoteRequest $quoteRequest,
    ): array {
        $ttl = (int) config('shipping.cache_ttl_seconds', 900);
        $cacheKey = 'shipping:rates:v2:'.sha1(json_encode([
            'provider' => $gateway->key(),
            'origin_postal' => $quoteRequest->origin['postalCode'],
            'origin_district' => strtolower($quoteRequest->origin['districtName']),
            'origin_lat' => round($quoteRequest->origin['latitude'], 4),
            'origin_lng' => round($quoteRequest->origin['longitude'], 4),
            'dest_postal' => $quoteRequest->destination['postalCode'],
            'dest_district' => strtolower($quoteRequest->destination['districtName']),
            'dest_lat' => round($quoteRequest->destination['latitude'], 4),
            'dest_lng' => round($quoteRequest->destination['longitude'], 4),
            'weight' => $quoteRequest->chargeableWeightGrams,
            'length' => $quoteRequest->lengthCm,
            'width' => $quoteRequest->widthCm,
            'height' => $quoteRequest->heightCm,
            'value' => $quoteRequest->itemValue,
        ]) ?: '');

        if ($ttl > 0) {
            $cached = Cache::get($cacheKey);

            if (is_array($cached) && $cached !== []) {
                $hydratedRates = [];

                foreach ($cached as $item) {
                    if (! is_array($item)) {
                        continue;
                    }

                    $rate = ShippingRateData::fromArray($item);

                    if ($rate instanceof ShippingRateData) {
                        $hydratedRates[] = $rate;
                    }
                }

                if ($hydratedRates !== []) {
                    return $hydratedRates;
                }
            }
        }

        $rates = $gateway->getRates($quoteRequest);

        if ($ttl > 0 && $rates !== []) {
            Cache::put(
                $cacheKey,
                array_map(
                    static fn (ShippingRateData $rate): array => $rate->toArray(),
                    $rates,
                ),
                $ttl,
            );
        }

        return $rates;
    }

    /**
     * @param  list<CartItem>  $cartItems
     */
    private function buildQuoteRequest(
        OfficeSetting $office,
        UserAddress $address,
        array $cartItems,
    ): ShippingQuoteRequest {
        $products = [];
        foreach ($cartItems as $item) {
            if ($item->product instanceof Product) {
                $products[] = $item->product;
            }
        }

        $pricingMap = $this->pricingEngine->resolveForProducts($products);

        $actualWeight = 0;
        $volumetricWeight = 0;
        $maxLength = 15;
        $maxWidth = 15;
        $maxHeight = 10;
        $itemValue = 0;

        foreach ($cartItems as $item) {
            $product = $item->product;
            if (! $product instanceof Product) {
                continue;
            }

            $quantity = max(1, $item->quantity);
            $unitWeight = $product->weight_grams > 0 ? $product->weight_grams : 250;
            $length = $product->length_cm > 0 ? $product->length_cm : 15;
            $width = $product->width_cm > 0 ? $product->width_cm : 15;
            $height = $product->height_cm > 0 ? $product->height_cm : 10;

            $actualWeight += $unitWeight * $quantity;
            $volumetricWeight += (int) ceil(($length * $width * $height) / 6) * $quantity;

            $maxLength = max($maxLength, $length);
            $maxWidth = max($maxWidth, $width);
            $maxHeight = max($maxHeight, $height);

            $effectivePrice = $pricingMap[$product->id]['effectivePrice'] ?? $product->price;
            $itemValue += $effectivePrice * $quantity;
        }

        $chargeableWeight = max(100, $actualWeight, $volumetricWeight);
        $distanceKm = $this->calculateHaversineKm(
            $office->latitude,
            $office->longitude,
            $address->latitude,
            $address->longitude,
        );

        return new ShippingQuoteRequest(
            origin: $this->formatOfficeOrigin($office),
            destination: [
                'name' => $address->recipient_name,
                'phone' => $address->phone,
                'provinceName' => $address->province_name,
                'cityName' => $address->city_name,
                'districtName' => $address->district_name,
                'postalCode' => $address->postal_code,
                'fullAddress' => $address->full_address,
                'latitude' => $address->latitude,
                'longitude' => $address->longitude,
            ],
            totalWeightGrams: max(100, $actualWeight),
            volumetricWeightGrams: $volumetricWeight,
            chargeableWeightGrams: $chargeableWeight,
            lengthCm: $maxLength,
            widthCm: $maxWidth,
            heightCm: $maxHeight,
            itemValue: max(1000, $itemValue),
            distanceKm: $distanceKm,
        );
    }

    /**
     * @return array{
     *     name: string,
     *     phone: string,
     *     provinceName: string,
     *     cityName: string,
     *     districtName: string,
     *     postalCode: string,
     *     fullAddress: string,
     *     latitude: float,
     *     longitude: float
     * }
     */
    private function formatOfficeOrigin(OfficeSetting $office): array
    {
        return [
            'name' => $office->name,
            'phone' => $office->phone,
            'provinceName' => $office->province_name,
            'cityName' => $office->city_name,
            'districtName' => $office->district_name,
            'postalCode' => $office->postal_code,
            'fullAddress' => $office->full_address,
            'latitude' => $office->latitude,
            'longitude' => $office->longitude,
        ];
    }

    /**
     * @param  iterable<int, CartItem>  $cartItems
     * @return list<CartItem>
     */
    private function collectValidCartItems(iterable $cartItems): array
    {
        $items = [];

        foreach ($cartItems as $item) {
            if ($item->product instanceof Product) {
                $items[] = $item;
            }
        }

        return $items;
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function resolveOrderCourierAndService(Order $order): array
    {
        $courierCode = is_string($order->shipping_courier_code) ? strtolower(trim($order->shipping_courier_code)) : '';
        $serviceCode = is_string($order->shipping_service_code) ? strtolower(trim($order->shipping_service_code)) : '';

        if ($courierCode !== '' && $serviceCode !== '') {
            return [$courierCode, $serviceCode];
        }

        $parts = explode(':', strtolower(trim($order->shipping_method)), 2);

        if (count($parts) === 2) {
            return [trim($parts[0]), trim($parts[1])];
        }

        return ['', ''];
    }

    private function findLockedOrderForEvent(NormalizedShippingEvent $event): ?Order
    {
        if ($event->bookingId !== null && $event->bookingId !== '') {
            $byBooking = Order::query()
                ->where('shipping_booking_id', $event->bookingId)
                ->lockForUpdate()
                ->first();

            if ($byBooking instanceof Order) {
                return $byBooking;
            }
        }

        if ($event->trackingNumber !== null && $event->trackingNumber !== '') {
            return Order::query()
                ->where('tracking_number', $event->trackingNumber)
                ->lockForUpdate()
                ->first();
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function recordWebhookLog(
        string $provider,
        NormalizedShippingEvent $event,
        array $payload,
        string $result,
    ): void {
        ShippingWebhookLog::query()->create([
            'provider' => $provider,
            'booking_id' => $event->bookingId,
            'tracking_number' => $event->trackingNumber,
            'event_status' => $event->status->value,
            'signature_valid' => true,
            'processing_result' => $result,
            'payload' => $payload,
            'received_at' => now(),
        ]);
    }

    /**
     * @param  array<string, mixed>  $payload
     * @param  list<string>  $keys
     */
    private function extractNullableString(array $payload, array $keys): ?string
    {
        foreach ($keys as $key) {
            $value = $payload[$key] ?? null;

            if (is_string($value) && trim($value) !== '') {
                return trim($value);
            }
        }

        return null;
    }
}
