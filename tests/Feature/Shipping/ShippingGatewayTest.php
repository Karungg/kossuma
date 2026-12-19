<?php

use App\Contracts\Cart\CartServiceInterface;
use App\Enums\Order\OrderStatus;
use App\Enums\Shipping\ShippingEventStatus;
use App\Exceptions\Shipping\ShippingGatewayException;
use App\Models\Cart\CartItem;
use App\Models\Order\Order;
use App\Models\Order\OrderStatusHistory;
use App\Models\Product\Product;
use App\Models\Role;
use App\Models\Shipping\ShippingWebhookLog;
use App\Models\User;
use App\Models\UserAddress;
use App\Services\Shipping\Drivers\KiriminAjaGateway;
use App\Services\Shipping\Drivers\MockShippingGateway;
use App\Services\Shipping\DTO\ShippingRateData;
use App\Services\Shipping\ShippingGatewayManager;
use App\Services\Shipping\ShippingService;
use Illuminate\Http\Client\Request as HttpClientRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

function createShippingAdmin(): User
{
    $role = Role::query()->firstOrCreate(['name' => 'Admin']);
    $user = User::factory()->create();
    $user->assignRole($role);

    return $user;
}

function createShippingCustomer(): User
{
    $role = Role::query()->firstOrCreate(['name' => 'Customer']);
    $user = User::factory()->create(['phone' => '081288776655']);
    $user->assignRole($role);

    return $user;
}

function configureKiriminAjaSandbox(): void
{
    config([
        'shipping.default' => 'kiriminaja',
        'shipping.drivers.kiriminaja.api_key' => 'ka-sandbox-test-key',
        'shipping.drivers.kiriminaja.webhook_secret' => 'ka-webhook-secret-123',
        'shipping.drivers.kiriminaja.is_production' => false,
        'shipping.drivers.kiriminaja.base_url' => 'https://tdev.kiriminaja.com',
        'shipping.drivers.kiriminaja.enabled_couriers' => ['gosend', 'paxel', 'jne'],
    ]);
}

test('shipping gateway manager switches drivers via config, resolves original provider per order, and blocks mock in production', function (): void {
    $manager = app(ShippingGatewayManager::class);

    config(['shipping.default' => 'mock']);
    expect($manager->driver())->toBeInstanceOf(MockShippingGateway::class);

    config(['shipping.default' => 'kiriminaja']);
    expect($manager->driver())->toBeInstanceOf(KiriminAjaGateway::class);

    $customer = createShippingCustomer();
    $orderFromMock = Order::factory()->create([
        'user_id' => $customer->id,
        'shipping_provider' => 'mock',
        'shipping_method' => 'gosend:sameday',
    ]);
    expect($manager->resolveForOrder($orderFromMock))->toBeInstanceOf(MockShippingGateway::class);

    $originalEnv = app()->environment();
    app()->detectEnvironment(static fn (): string => 'production');

    try {
        expect(fn () => $manager->driver('mock'))
            ->toThrow(ShippingGatewayException::class);
    } finally {
        app()->detectEnvironment(static fn (): string => $originalEnv);
    }
});

test('kiriminaja adapter resolves cached subdistricts, quotes canonical rates, creates and cancels bookings, and parses signed webhooks', function (): void {
    Cache::flush();
    configureKiriminAjaSandbox();

    $customer = createShippingCustomer();
    $address = UserAddress::factory()->default()->create([
        'user_id' => $customer->id,
        'district_name' => 'Tanah Sareal',
        'city_name' => 'Kota Bogor',
        'postal_code' => '16161',
        'latitude' => -6.561234,
        'longitude' => 106.798765,
    ]);
    $product = Product::factory()->create([
        'price' => 45000,
        'weight_grams' => 500,
        'length_cm' => 20,
        'width_cm' => 15,
        'height_cm' => 10,
        'stock' => 10,
        'is_active' => true,
    ]);

    app(CartServiceInterface::class)->addItem($customer, null, $product->id, 1);

    Http::fake([
        'https://tdev.kiriminaja.com/api/mitra/v6.1/addresses*' => static function (HttpClientRequest $request) {
            $search = (string) ($request['search'] ?? '');

            if (str_contains(strtolower($search), 'tanah sareal') || $search === '16161') {
                return Http::response([
                    'status' => true,
                    'data' => [
                        ['id' => 5012, 'subdistrict_name' => 'Tanah Sareal', 'postal_code' => '16161'],
                    ],
                ], 200);
            }

            return Http::response([
                'status' => true,
                'data' => [
                    ['id' => 5001, 'subdistrict_name' => 'Bogor Tengah', 'postal_code' => '16114'],
                ],
            ], 200);
        },
        'https://tdev.kiriminaja.com/api/mitra/v6.1/shipping_price' => Http::response([
            'status' => true,
            'results' => [
                [
                    'service' => 'paxel',
                    'service_type' => 'sameday',
                    'service_name' => 'Paxel Kirim Hari yang Sama',
                    'cost' => 18000,
                    'etd' => '4-6 jam',
                ],
                [
                    'service' => 'jne',
                    'service_type' => 'reg',
                    'service_name' => 'JNE Reguler',
                    'cost' => 11000,
                    'etd' => '1-2',
                ],
            ],
        ], 200),
        'https://tdev.kiriminaja.com/api/mitra/v6.1/order' => Http::response([
            'status' => true,
            'data' => [
                'order_id' => 'KA-BOOK-7788',
                'awb' => 'PXLAWB990011',
                'tracking_url' => 'https://track.kiriminaja.com/PXLAWB990011',
                'courier_name' => 'Paxel Kirim Hari yang Sama',
                'status' => 'booked',
            ],
        ], 200),
        'https://tdev.kiriminaja.com/api/mitra/v6.1/order/cancel' => Http::response([
            'status' => true,
        ], 200),
    ]);

    $response = $this->actingAs($customer)
        ->postJson(route('checkout.shipping.rates'), [
            'user_address_id' => $address->id,
        ])
        ->assertOk()
        ->assertJsonPath('gateway.driver', 'kiriminaja')
        ->assertJsonPath('shippingOptions.0.id', 'jne:reg')
        ->assertJsonPath('shippingOptions.0.price', 11000)
        ->assertJsonPath('shippingOptions.1.id', 'paxel:sameday')
        ->assertJsonPath('shippingOptions.1.price', 18000)
        ->assertJsonPath('shippingOptions.2.id', ShippingService::PICKUP_METHOD_ID);

    expect($response->json('shippingOptions'))->toHaveCount(3);

    $this->actingAs($customer)
        ->post(route('checkout.store'), [
            'idempotency_key' => (string) Str::uuid(),
            'user_address_id' => $address->id,
            'shipping_method' => 'paxel:sameday',
            'payment_method' => 'cod',
        ])
        ->assertRedirect();

    $order = Order::query()->where('user_id', $customer->id)->latest('id')->firstOrFail();
    expect($order->shipping_provider)->toBe('kiriminaja');
    expect($order->shipping_method)->toBe('paxel:sameday');
    expect($order->shipping_courier_code)->toBe('paxel');
    expect($order->shipping_service_code)->toBe('sameday');
    expect($order->shipping_fee)->toBe(18000);

    $admin = createShippingAdmin();
    $this->actingAs($admin)
        ->post(route('admin.orders.book-courier', ['order' => $order->id]))
        ->assertRedirect();

    $order->refresh();
    expect($order->status)->toBe(OrderStatus::Shipped);
    expect($order->shipping_booking_id)->toBe('KA-BOOK-7788');
    expect($order->tracking_number)->toBe('PXLAWB990011');
    expect($order->tracking_url)->toBe('https://track.kiriminaja.com/PXLAWB990011');

    $addressCalls = Http::recorded(static fn (HttpClientRequest $req): bool => str_contains($req->url(), '/api/mitra/v6.1/addresses'));
    expect($addressCalls)->toHaveCount(2);

    $gateway = app(ShippingGatewayManager::class)->driver('kiriminaja');
    expect($gateway->cancelBooking('KA-BOOK-7788'))->toBeTrue();
});

test('checkout shipping rates scale with haversine distance and volumetric weight and degrade gracefully to pickup on gateway failure', function (): void {
    Cache::flush();
    config(['shipping.default' => 'mock']);

    $customer = createShippingCustomer();
    $otherCustomer = createShippingCustomer();

    $nearAddress = UserAddress::factory()->default()->create([
        'user_id' => $customer->id,
        'latitude' => -6.597500,
        'longitude' => 106.792000,
    ]);
    $farAddress = UserAddress::factory()->create([
        'user_id' => $customer->id,
        'is_default' => false,
        'latitude' => -6.480000,
        'longitude' => 106.850000,
    ]);
    $otherAddress = UserAddress::factory()->default()->create([
        'user_id' => $otherCustomer->id,
    ]);

    $bulkyProduct = Product::factory()->create([
        'price' => 30000,
        'weight_grams' => 200,
        'length_cm' => 30,
        'width_cm' => 30,
        'height_cm' => 20,
        'stock' => 10,
        'is_active' => true,
    ]);

    app(CartServiceInterface::class)->addItem($customer, null, $bulkyProduct->id, 1);

    $nearResponse = $this->actingAs($customer)
        ->postJson(route('checkout.shipping.rates'), ['user_address_id' => $nearAddress->id])
        ->assertOk();

    $farResponse = $this->actingAs($customer)
        ->postJson(route('checkout.shipping.rates'), ['user_address_id' => $farAddress->id])
        ->assertOk();

    $nearGosend = collect($nearResponse->json('shippingOptions'))->firstWhere('id', 'gosend:sameday');
    $farGosend = collect($farResponse->json('shippingOptions'))->firstWhere('id', 'gosend:sameday');

    expect($nearGosend)->not->toBeNull();
    expect($farGosend)->not->toBeNull();
    expect($farGosend['price'])->toBeGreaterThan($nearGosend['price']);
    expect($nearGosend['description'])->toContain('3 kg');

    $idorResponse = $this->actingAs($customer)
        ->postJson(route('checkout.shipping.rates'), ['user_address_id' => $otherAddress->id])
        ->assertOk();
    expect($idorResponse->json('shippingOptions'))->toHaveCount(1);
    expect($idorResponse->json('shippingOptions.0.id'))->toBe(ShippingService::PICKUP_METHOD_ID);

    Cache::flush();
    configureKiriminAjaSandbox();
    Http::fake([
        'https://tdev.kiriminaja.com/*' => Http::response(['message' => 'Service Unavailable'], 503),
    ]);

    $fallbackResponse = $this->actingAs($customer)
        ->postJson(route('checkout.shipping.rates'), ['user_address_id' => $nearAddress->id])
        ->assertOk();

    expect($fallbackResponse->json('shippingOptions'))->toHaveCount(1);
    expect($fallbackResponse->json('shippingOptions.0.id'))->toBe(ShippingService::PICKUP_METHOD_ID);
});

test('admin book courier enforces role authorization, prevents double booking or pickup booking, and surfaces tracking url in admin and customer views', function (): void {
    config(['shipping.default' => 'mock']);

    $admin = createShippingAdmin();
    $customer = createShippingCustomer();

    $deliveryOrder = Order::factory()->create([
        'user_id' => $customer->id,
        'status' => OrderStatus::Processing,
        'shipping_method' => 'gosend:sameday',
        'shipping_provider' => 'mock',
        'shipping_courier_code' => 'gosend',
        'shipping_service_code' => 'sameday',
        'shipping_courier' => 'GoSend (Kirim Hari yang Sama)',
        'shipping_booking_id' => null,
        'tracking_number' => null,
        'tracking_url' => null,
    ]);

    $pickupOrder = Order::factory()->create([
        'user_id' => $customer->id,
        'status' => OrderStatus::Processing,
        'shipping_method' => ShippingService::PICKUP_METHOD_ID,
        'shipping_provider' => 'pickup',
        'shipping_courier_code' => 'pickup',
        'shipping_service_code' => 'store',
        'shipping_courier' => 'Ambil Sendiri di Koperasi',
    ]);

    $this->post(route('admin.orders.book-courier', ['order' => $deliveryOrder->id]))
        ->assertNotFound();

    $this->actingAs($customer)
        ->post(route('admin.orders.book-courier', ['order' => $deliveryOrder->id]))
        ->assertNotFound();

    $this->actingAs($admin)
        ->post(route('admin.orders.book-courier', ['order' => $pickupOrder->id]))
        ->assertSessionHasErrors('order');

    $this->actingAs($admin)
        ->post(route('admin.orders.book-courier', ['order' => $deliveryOrder->id]))
        ->assertRedirect();

    $deliveryOrder->refresh();
    expect($deliveryOrder->status)->toBe(OrderStatus::Shipped);
    expect($deliveryOrder->shipping_booking_id)->not->toBeNull();
    expect($deliveryOrder->tracking_number)->not->toBeNull();
    expect($deliveryOrder->tracking_url)->toContain('https://tracking.kossuma.local/live/');

    $this->actingAs($admin)
        ->post(route('admin.orders.book-courier', ['order' => $deliveryOrder->id]))
        ->assertSessionHasErrors('order');

    $this->actingAs($admin)
        ->get(route('admin.orders.show', ['order' => $deliveryOrder->id]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/orders/show')
            ->where('order.shippingBookingId', $deliveryOrder->shipping_booking_id)
            ->where('order.trackingUrl', $deliveryOrder->tracking_url)
            ->where('order.actions.canBookCourier', false));

    $this->actingAs($customer)
        ->get(route('customer.orders.index', ['status' => OrderStatus::Shipped->value]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('customer/orders/index')
            ->where('orders.data.0.id', $deliveryOrder->id)
            ->where('orders.data.0.trackingUrl', $deliveryOrder->tracking_url));
});

test('universal shipping webhook validates signatures, handles idempotent tracking updates, and ignores completed or cancelled orders', function (): void {
    config([
        'shipping.default' => 'mock',
        'shipping.drivers.mock.webhook_secret' => 'test-shipping-secret',
    ]);

    $customer = createShippingCustomer();

    $order = Order::factory()->create([
        'user_id' => $customer->id,
        'status' => OrderStatus::Processing,
        'shipping_method' => 'paxel:sameday',
        'shipping_provider' => 'mock',
        'shipping_booking_id' => 'MOCK-PAXEL-1001',
        'tracking_number' => 'KSMPXL00001',
    ]);

    $completedOrder = Order::factory()->create([
        'user_id' => $customer->id,
        'status' => OrderStatus::Completed,
        'shipping_method' => 'paxel:sameday',
        'shipping_provider' => 'mock',
        'shipping_booking_id' => 'MOCK-PAXEL-DONE',
        'tracking_number' => 'KSMPXL99999',
    ]);

    $this->postJson(route('webhooks.shipping', ['provider' => 'unknown']), [
        'booking_id' => 'MOCK-PAXEL-1001',
    ])->assertNotFound()->assertJsonPath('status', 'unknown_provider');

    $payload = [
        'booking_id' => 'MOCK-PAXEL-1001',
        'tracking_number' => 'KSMPXL00001',
        'status' => ShippingEventStatus::PickedUp->value,
        'title' => 'Paket Diambil Kurir',
        'description' => 'Kurir Paxel telah menjemput paket di Kossuma Bogor.',
        'location' => 'Bogor Tengah',
        'tracking_url' => 'https://tracking.kossuma.local/live/KSMPXL00001',
    ];
    $rawBody = json_encode($payload, JSON_THROW_ON_ERROR);
    $validSignature = hash_hmac('sha256', $rawBody, 'test-shipping-secret');

    $this->call(
        'POST',
        route('webhooks.shipping', ['provider' => 'mock']),
        [],
        [],
        [],
        [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_X_WEBHOOK_SIGNATURE' => 'invalid-signature',
        ],
        $rawBody,
    )->assertForbidden()->assertJsonPath('status', 'invalid_signature');

    expect(ShippingWebhookLog::query()->where('processing_result', 'invalid_signature')->count())->toBe(1);

    $this->call(
        'POST',
        route('webhooks.shipping', ['provider' => 'mock']),
        [],
        [],
        [],
        [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_X_WEBHOOK_SIGNATURE' => $validSignature,
        ],
        $rawBody,
    )->assertOk()->assertJsonPath('status', 'processed');

    $order->refresh();
    expect($order->status)->toBe(OrderStatus::Shipped);
    expect($order->tracking_url)->toBe('https://tracking.kossuma.local/live/KSMPXL00001');
    expect(OrderStatusHistory::query()->where('order_id', $order->id)->where('actor_type', 'courier')->count())->toBe(1);

    $this->call(
        'POST',
        route('webhooks.shipping', ['provider' => 'mock']),
        [],
        [],
        [],
        [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_X_WEBHOOK_SIGNATURE' => $validSignature,
        ],
        $rawBody,
    )->assertOk()->assertJsonPath('status', 'ignored_duplicate');

    expect(OrderStatusHistory::query()->where('order_id', $order->id)->where('actor_type', 'courier')->count())->toBe(1);

    $terminalPayload = [
        'booking_id' => 'MOCK-PAXEL-DONE',
        'tracking_number' => 'KSMPXL99999',
        'status' => ShippingEventStatus::InTransit->value,
        'title' => 'Paket Dalam Perjalanan',
        'description' => 'Terlambat diterima webhook.',
        'location' => 'Bogor Utara',
    ];
    $terminalBody = json_encode($terminalPayload, JSON_THROW_ON_ERROR);
    $terminalSignature = hash_hmac('sha256', $terminalBody, 'test-shipping-secret');

    $this->call(
        'POST',
        route('webhooks.shipping', ['provider' => 'mock']),
        [],
        [],
        [],
        [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_X_WEBHOOK_SIGNATURE' => $terminalSignature,
        ],
        $terminalBody,
    )->assertOk()->assertJsonPath('status', 'ignored_terminal_status');

    expect($completedOrder->fresh()->status)->toBe(OrderStatus::Completed);
});

test('shipping rate cache hydrates ShippingRateData cleanly when cache serializes with serializable_classes disabled', function (): void {
    config([
        'shipping.default' => 'mock',
        'shipping.rate_cache_ttl' => 120,
        'cache.serializable_classes' => false,
        'cache.stores.array.serialize' => true,
    ]);

    Cache::flush();

    $customer = createShippingCustomer();
    $address = UserAddress::factory()->default()->create([
        'user_id' => $customer->id,
    ]);
    $product = Product::factory()->create([
        'name' => 'Pempek Kapal Selam',
        'price' => 30000,
        'stock' => 5,
        'is_active' => true,
    ]);

    app(CartServiceInterface::class)->addItem($customer, null, $product->id, 1);

    $cartItems = CartItem::query()->with('product')->get();
    $shippingService = app(ShippingService::class);

    $options = $shippingService->getCheckoutShippingOptions($customer, $address, $cartItems);

    expect($options)->not->toBeEmpty();

    $gatewayOption = collect($options)->first(
        static fn (array $option): bool => $option['id'] !== ShippingService::PICKUP_METHOD_ID,
    );

    expect($gatewayOption)->not->toBeNull();

    $resolved = $shippingService->resolveRateForCheckout(
        $customer,
        $address,
        $cartItems,
        (string) $gatewayOption['id'],
    );

    expect($resolved)->toBeInstanceOf(ShippingRateData::class);
    expect($resolved->id)->toBe($gatewayOption['id']);
    expect($resolved->price)->toBe($gatewayOption['price']);
});
