<?php

use App\Contracts\Cart\CartServiceInterface;
use App\Enums\Order\OrderStatus;
use App\Enums\Payment\PaymentAttemptStatus;
use App\Exceptions\Payment\PaymentGatewayException;
use App\Models\Order\Order;
use App\Models\Payment\PaymentAttempt;
use App\Models\Payment\PaymentWebhookLog;
use App\Models\Product\Product;
use App\Models\Promotion\Voucher;
use App\Models\Role;
use App\Models\User;
use App\Models\UserAddress;
use App\Services\Payment\Drivers\MidtransGateway;
use App\Services\Payment\DTO\PaymentCheckoutPayload;
use App\Services\Payment\PaymentGatewayManager;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request as HttpClientRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

function configureMidtransSandbox(): void
{
    config([
        'payment.default' => 'midtrans',
        'payment.expiry_minutes' => 1440,
        'payment.drivers.midtrans.merchant_id' => 'G123456789',
        'payment.drivers.midtrans.client_key' => 'SB-Mid-client-TestClientKey123',
        'payment.drivers.midtrans.server_key' => 'SB-Mid-server-TestServerKey123',
        'payment.drivers.midtrans.signature_secret_key' => null,
        'payment.drivers.midtrans.is_production' => false,
        'payment.drivers.midtrans.enabled_payments' => [],
    ]);
}

function buildMidtransSignature(string $orderId, string $statusCode, string $rawGrossAmount, string $serverKey = 'SB-Mid-server-TestServerKey123'): string
{
    return hash('sha512', $orderId.$statusCode.$rawGrossAmount.$serverKey);
}

function buildSampleCheckoutPayload(string $providerOrderId = 'KSM-TEST-1', int $grossAmount = 10000): PaymentCheckoutPayload
{
    return new PaymentCheckoutPayload(
        orderId: 1,
        orderNumber: 'KSM-TEST',
        providerOrderId: $providerOrderId,
        grossAmount: $grossAmount,
        items: [[
            'id' => 'PROD-1',
            'name' => 'Produk Uji',
            'price' => $grossAmount,
            'quantity' => 1,
        ]],
        customerName: 'Pelanggan Uji',
        customerEmail: 'customer@example.test',
        customerPhone: '081234567890',
        shippingAddress: [
            'recipientName' => 'Pelanggan Uji',
            'phone' => '081234567890',
            'fullAddress' => 'Jl. Merdeka No. 22',
            'city' => 'Kota Bogor',
            'postalCode' => '16114',
        ],
        expiryAt: now()->addHours(24),
        finishUrl: 'http://localhost/checkout/payment/1?from=gateway',
    );
}

beforeEach(function (): void {
    configureMidtransSandbox();
});

test('customer completes online midtrans sandbox checkout and valid settlement webhook marks order paid', function (): void {
    $customer = User::factory()->create(['phone' => '081288441122']);
    $address = UserAddress::factory()->default()->create(['user_id' => $customer->id]);
    Voucher::factory()->create([
        'code' => 'DISKON10K',
        'discount_value' => 10000,
        'min_purchase_amount' => 30000,
    ]);
    $product = Product::factory()->create([
        'name' => 'Risol Mayo Smoked Beef',
        'price' => 35000,
        'stock' => 5,
        'is_active' => true,
    ]);

    app(CartServiceInterface::class)->addItem($customer, null, $product->id, 1);

    Http::fake([
        'https://app.sandbox.midtrans.com/snap/v1/transactions' => Http::response([
            'token' => 'snap-token-happy-001',
            'redirect_url' => 'https://app.sandbox.midtrans.com/snap/v4/redirection/snap-token-happy-001',
        ], 201),
    ]);

    $idempotencyKey = (string) Str::uuid();

    $this->actingAs($customer);
    $response = $this->post(route('checkout.store'), [
        'idempotency_key' => $idempotencyKey,
        'user_address_id' => $address->id,
        'shipping_method' => 'gosend:sameday',
        'voucher_code' => 'DISKON10K',
        'payment_method' => 'online',
        'customer_note' => 'Tolong kirim dalam keadaan beku',
    ]);

    $order = Order::query()->where('user_id', $customer->id)->firstOrFail();
    $expectedTotal = 35000 + $order->shipping_fee - 10000 + 1000;

    expect($order->subtotal)->toBe(35000);
    expect($order->shipping_method)->toBe('gosend:sameday');
    expect($order->shipping_provider)->toBe('mock');
    expect($order->shipping_fee)->toBeGreaterThan(0);
    expect($order->discount_amount)->toBe(10000);
    expect($order->service_fee)->toBe(1000);
    expect($order->total_amount)->toBe($expectedTotal);
    expect($order->status)->toBe(OrderStatus::PendingPayment);
    expect($order->payment_method)->toBe('online');
    expect($order->payment_provider)->toBe('midtrans');
    expect($order->payment_status)->toBe(PaymentAttemptStatus::AwaitingPayment->value);
    expect($order->latestPaymentAttempt?->client_token)->toBe('snap-token-happy-001');
    expect($product->fresh()->stock)->toBe(4);
    expect($customer->cart()->first()->items()->count())->toBe(0);

    $response->assertRedirect(route('checkout.payment.show', ['order' => $order->id]));

    Http::assertSent(function (HttpClientRequest $request) use ($order, $expectedTotal): bool {
        $data = $request->data();
        $itemsSum = collect($data['item_details'] ?? [])
            ->sum(fn (array $item): int => (int) $item['price'] * (int) $item['quantity']);

        return $request->url() === 'https://app.sandbox.midtrans.com/snap/v1/transactions'
            && (int) ($data['transaction_details']['gross_amount'] ?? 0) === $expectedTotal
            && $itemsSum === $expectedTotal
            && ($data['transaction_details']['order_id'] ?? '') === "{$order->order_number}-1"
            && (int) ($data['expiry']['duration'] ?? 0) >= 1435
            && ($data['credit_card']['secure'] ?? false) === true;
    });

    $providerOrderId = (string) $order->payment_reference;
    $rawGrossAmount = number_format($expectedTotal, 2, '.', '');
    $webhookPayload = [
        'order_id' => $providerOrderId,
        'status_code' => '200',
        'gross_amount' => $rawGrossAmount,
        'transaction_id' => 'midtrans-tx-99001',
        'transaction_status' => 'settlement',
        'fraud_status' => 'accept',
        'payment_type' => 'qris',
        'signature_key' => buildMidtransSignature($providerOrderId, '200', $rawGrossAmount),
    ];

    $this->postJson(route('webhooks.payments', ['provider' => 'midtrans']), $webhookPayload)
        ->assertOk()
        ->assertJsonPath('status', 'processed');

    $order->refresh();
    expect($order->status)->toBe(OrderStatus::Processing);
    expect($order->payment_status)->toBe('paid');
    expect($order->payment_channel)->toBe('QRIS');
    expect($order->provider_transaction_id)->toBe('midtrans-tx-99001');
    expect($order->paid_at)->not->toBeNull();

    $log = PaymentWebhookLog::query()->where('provider_order_id', $providerOrderId)->firstOrFail();
    expect($log->provider)->toBe('midtrans');
    expect($log->signature_valid)->toBeTrue();
    expect($log->processing_result)->toBe('processed');
    expect($log->payload)->not->toHaveKey('signature_key');
});

test('customer can place cod pickup order without calling payment gateway', function (): void {
    $customer = User::factory()->create();
    $product = Product::factory()->create(['price' => 25000, 'stock' => 3, 'is_active' => true]);

    app(CartServiceInterface::class)->addItem($customer, null, $product->id, 2);

    Http::fake();

    $this->actingAs($customer)
        ->post(route('checkout.store'), [
            'idempotency_key' => (string) Str::uuid(),
            'shipping_method' => 'pickup:store',
            'payment_method' => 'cod',
        ])
        ->assertRedirect();

    Http::assertNothingSent();

    $order = Order::query()->where('user_id', $customer->id)->firstOrFail();
    expect($order->status)->toBe(OrderStatus::Processing);
    expect($order->payment_method)->toBe('cod');
    expect($order->payment_provider)->toBeNull();
    expect($order->payment_status)->toBe('unpaid');
    expect($order->total_amount)->toBe(51000); // 2 * 25,000 + 1,000 service fee
    expect($product->fresh()->stock)->toBe(1);
});

test('rule 1: duplicate checkout clicks with same idempotency key create only one order and decrement stock once', function (): void {
    $customer = User::factory()->create();
    $address = UserAddress::factory()->default()->create(['user_id' => $customer->id]);
    $product = Product::factory()->create(['price' => 40000, 'stock' => 5, 'is_active' => true]);

    app(CartServiceInterface::class)->addItem($customer, null, $product->id, 2);

    Http::fake([
        'https://app.sandbox.midtrans.com/snap/v1/transactions' => Http::response([
            'token' => 'snap-token-idempotent',
            'redirect_url' => 'https://app.sandbox.midtrans.com/snap/v4/redirection/snap-token-idempotent',
        ], 201),
    ]);

    $idempotencyKey = (string) Str::uuid();
    $payload = [
        'idempotency_key' => $idempotencyKey,
        'user_address_id' => $address->id,
        'shipping_method' => 'gosend:sameday',
        'payment_method' => 'online',
    ];

    $this->actingAs($customer);
    $firstResponse = $this->post(route('checkout.store'), $payload);
    $secondResponse = $this->post(route('checkout.store'), $payload);

    $orders = Order::query()->where('user_id', $customer->id)->get();
    expect($orders)->toHaveCount(1);
    expect($product->fresh()->stock)->toBe(3);

    $order = $orders->firstOrFail();
    $firstResponse->assertRedirect(route('checkout.payment.show', ['order' => $order->id]));
    $secondResponse->assertRedirect(route('checkout.payment.show', ['order' => $order->id]));

    Http::assertSentCount(1);
});

test('rule 2: when only 1 stock remains, second customer checkout fails cleanly without overselling', function (): void {
    $customerA = User::factory()->create();
    $customerB = User::factory()->create();
    $addressA = UserAddress::factory()->default()->create(['user_id' => $customerA->id]);
    $addressB = UserAddress::factory()->default()->create(['user_id' => $customerB->id]);

    $product = Product::factory()->create([
        'name' => 'Dimsum Ayam Udang',
        'price' => 30000,
        'stock' => 1,
        'is_active' => true,
    ]);

    $cartService = app(CartServiceInterface::class);
    $cartService->addItem($customerA, null, $product->id, 1);
    $cartService->addItem($customerB, null, $product->id, 1);

    Http::fake([
        'https://app.sandbox.midtrans.com/snap/v1/transactions' => Http::response([
            'token' => 'snap-token-stock-race',
            'redirect_url' => 'https://app.sandbox.midtrans.com/snap/v4/redirection/snap-token-stock-race',
        ], 201),
    ]);

    $this->actingAs($customerA)
        ->post(route('checkout.store'), [
            'idempotency_key' => (string) Str::uuid(),
            'user_address_id' => $addressA->id,
            'shipping_method' => 'gosend:sameday',
            'payment_method' => 'online',
        ])
        ->assertRedirect();

    expect($product->fresh()->stock)->toBe(0);
    expect(Order::query()->where('user_id', $customerA->id)->count())->toBe(1);

    $this->actingAs($customerB)
        ->post(route('checkout.store'), [
            'idempotency_key' => (string) Str::uuid(),
            'user_address_id' => $addressB->id,
            'shipping_method' => 'gosend:sameday',
            'payment_method' => 'online',
        ])
        ->assertSessionHasErrors('stock');

    expect($product->fresh()->stock)->toBe(0);
    expect(Order::query()->where('user_id', $customerB->id)->count())->toBe(0);
});

test('rule 3: slow internet or gateway timeout keeps order recoverable and retry issues new attempt', function (): void {
    $customer = User::factory()->create();
    $address = UserAddress::factory()->default()->create(['user_id' => $customer->id]);
    $product = Product::factory()->create(['price' => 35000, 'stock' => 5, 'is_active' => true]);

    app(CartServiceInterface::class)->addItem($customer, null, $product->id, 1);

    $snapAttemptCounter = 0;

    Http::fake([
        'https://app.sandbox.midtrans.com/snap/v1/transactions' => static function () use (&$snapAttemptCounter) {
            $snapAttemptCounter++;

            if ($snapAttemptCounter === 1) {
                throw new ConnectionException('Connection timed out');
            }

            return Http::response([
                'token' => 'snap-token-retry-002',
                'redirect_url' => 'https://app.sandbox.midtrans.com/snap/v4/redirection/snap-token-retry-002',
            ], 201);
        },
        'https://api.sandbox.midtrans.com/v2/*/status' => Http::response([
            'status_code' => '404',
            'status_message' => "Transaction doesn't exist.",
        ], 404),
    ]);

    $this->actingAs($customer)
        ->post(route('checkout.store'), [
            'idempotency_key' => (string) Str::uuid(),
            'user_address_id' => $address->id,
            'shipping_method' => 'gosend:sameday',
            'payment_method' => 'online',
        ])
        ->assertRedirect();

    $order = Order::query()->where('user_id', $customer->id)->firstOrFail();
    expect($order->status)->toBe(OrderStatus::PendingPayment);
    expect($order->payment_status)->toBe(PaymentAttemptStatus::Failed->value);
    expect($order->latestPaymentAttempt?->client_token)->toBeNull();

    $this->get(route('checkout.payment.show', ['order' => $order->id]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('customer/payment/index')
            ->where('payment.canRetry', true)
            ->where('payment.canPay', false));

    // Now gateway recovers and customer clicks retry
    $this->post(route('checkout.payment.retry', ['order' => $order->id]))
        ->assertRedirect(route('checkout.payment.show', ['order' => $order->id]));

    $order->refresh();
    expect($order->payment_status)->toBe(PaymentAttemptStatus::AwaitingPayment->value);
    expect($order->payment_reference)->toBe("{$order->order_number}-2");
    expect($order->latestPaymentAttempt?->client_token)->toBe('snap-token-retry-002');
    expect(PaymentAttempt::query()->where('order_id', $order->id)->count())->toBe(2);
});

test('rule 4: reopening payment page reuses active session, sync handles 404 safely and settlement updates status, and another user is forbidden', function (): void {
    $customer = User::factory()->create();
    $intruder = User::factory()->create();
    $address = UserAddress::factory()->default()->create(['user_id' => $customer->id]);
    $product = Product::factory()->create(['price' => 35000, 'stock' => 4, 'is_active' => true]);

    app(CartServiceInterface::class)->addItem($customer, null, $product->id, 1);

    $statusCallCounter = 0;

    Http::fake([
        'https://app.sandbox.midtrans.com/snap/v1/transactions' => Http::response([
            'token' => 'snap-token-resume-001',
            'redirect_url' => 'https://app.sandbox.midtrans.com/snap/v4/redirection/snap-token-resume-001',
        ], 201),
        'https://api.sandbox.midtrans.com/v2/*/status' => static function (HttpClientRequest $request) use (&$statusCallCounter, $customer) {
            $statusCallCounter++;

            if ($statusCallCounter === 1) {
                return Http::response([
                    'status_code' => '404',
                    'status_message' => "Transaction doesn't exist.",
                ], 404);
            }

            preg_match('#/v2/([^/]+)/status#', $request->url(), $matches);
            $providerOrderId = $matches[1] ?? '';
            $order = Order::query()->where('user_id', $customer->id)->firstOrFail();

            return Http::response([
                'order_id' => $providerOrderId,
                'status_code' => '200',
                'gross_amount' => number_format($order->total_amount, 2, '.', ''),
                'transaction_id' => 'midtrans-sync-777',
                'transaction_status' => 'settlement',
                'fraud_status' => 'accept',
                'payment_type' => 'bank_transfer',
                'va_numbers' => [['bank' => 'bca', 'va_number' => '1234567890']],
            ], 200);
        },
    ]);

    $this->actingAs($customer)->post(route('checkout.store'), [
        'idempotency_key' => (string) Str::uuid(),
        'user_address_id' => $address->id,
        'shipping_method' => 'gosend:sameday',
        'payment_method' => 'online',
    ]);

    $order = Order::query()->where('user_id', $customer->id)->firstOrFail();

    // Intruder cannot inspect, retry, or sync another customer's payment
    $this->actingAs($intruder)
        ->get(route('checkout.payment.show', ['order' => $order->id]))
        ->assertForbidden();
    $this->actingAs($intruder)
        ->post(route('checkout.payment.sync', ['order' => $order->id]))
        ->assertForbidden();

    // Customer returns after closing browser -> reuses exact same token with 0 extra Snap API calls
    $this->actingAs($customer)
        ->get(route('checkout.payment.show', ['order' => $order->id]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('customer/payment/index')
            ->where('payment.clientToken', 'snap-token-resume-001')
            ->where('payment.displayMode', 'popup')
            ->where('payment.canPay', true));

    $snapCalls = Http::recorded(fn (HttpClientRequest $request): bool => str_contains($request->url(), '/snap/v1/transactions'));
    expect($snapCalls)->toHaveCount(1);

    // Sync while user hasn't picked a payment method yet -> 404 must keep order pending_payment safely
    $this->post(route('checkout.payment.sync', ['order' => $order->id]))
        ->assertRedirect(route('checkout.payment.show', ['order' => $order->id]));

    expect($order->fresh()->status)->toBe(OrderStatus::PendingPayment);

    // Sync after user paid in m-Banking -> settlement transitions order to processing + paid
    $this->post(route('checkout.payment.sync', ['order' => $order->id]))
        ->assertRedirect(route('checkout.payment.show', ['order' => $order->id]));

    $order->refresh();
    expect($order->status)->toBe(OrderStatus::Processing);
    expect($order->payment_status)->toBe('paid');
    expect($order->payment_channel)->toBe('Virtual Account BCA');
});

test('webhook enforces sha512 signature, monotonic state transitions, single restock, failure status, test ping, and late settlement admin alert', function (): void {
    $adminRole = Role::query()->firstOrCreate(['name' => 'Admin']);
    $admin = User::factory()->create();
    $admin->assignRole($adminRole);

    $customer = User::factory()->create();
    $address = UserAddress::factory()->default()->create(['user_id' => $customer->id]);
    $product = Product::factory()->create(['price' => 30000, 'stock' => 5, 'is_active' => true]);

    app(CartServiceInterface::class)->addItem($customer, null, $product->id, 2);

    Http::fake([
        'https://app.sandbox.midtrans.com/snap/v1/transactions' => Http::response([
            'token' => 'snap-token-webhook-001',
            'redirect_url' => 'https://app.sandbox.midtrans.com/snap/v4/redirection/snap-token-webhook-001',
        ], 201),
    ]);

    $this->actingAs($customer)->post(route('checkout.store'), [
        'idempotency_key' => (string) Str::uuid(),
        'user_address_id' => $address->id,
        'shipping_method' => 'gosend:sameday',
        'payment_method' => 'online',
    ]);

    $order = Order::query()->where('user_id', $customer->id)->firstOrFail();
    $providerOrderId = (string) $order->payment_reference;
    $rawGrossAmount = number_format($order->total_amount, 2, '.', '');
    $webhookUrl = route('webhooks.payments', ['provider' => 'midtrans']);

    // 1. Invalid signature -> 403 Forbidden
    $this->postJson($webhookUrl, [
        'order_id' => $providerOrderId,
        'status_code' => '200',
        'gross_amount' => $rawGrossAmount,
        'transaction_status' => 'settlement',
        'signature_key' => 'tampered-signature',
    ])->assertForbidden();

    expect($order->fresh()->status)->toBe(OrderStatus::PendingPayment);

    // 2. Midtrans Dashboard test ping -> 200 OK
    $testOrderId = 'payment_notif_test_G123456789_001';
    $this->postJson($webhookUrl, [
        'order_id' => $testOrderId,
        'status_code' => '200',
        'gross_amount' => '10000.00',
        'transaction_status' => 'settlement',
        'signature_key' => buildMidtransSignature($testOrderId, '200', '10000.00'),
    ])->assertOk()->assertJsonPath('status', 'test_notification');

    // 3. Valid settlement followed by duplicate settlement + late out-of-order pending & expire
    $settlementPayload = [
        'order_id' => $providerOrderId,
        'status_code' => '200',
        'gross_amount' => $rawGrossAmount,
        'transaction_id' => 'tx-paid-001',
        'transaction_status' => 'settlement',
        'fraud_status' => 'accept',
        'payment_type' => 'gopay',
        'signature_key' => buildMidtransSignature($providerOrderId, '200', $rawGrossAmount),
    ];

    $this->postJson($webhookUrl, $settlementPayload)->assertOk()->assertJsonPath('status', 'processed');
    $this->postJson($webhookUrl, $settlementPayload)->assertOk()->assertJsonPath('status', 'ignored_duplicate');

    $this->postJson($webhookUrl, [
        'order_id' => $providerOrderId,
        'status_code' => '201',
        'gross_amount' => $rawGrossAmount,
        'transaction_id' => 'tx-paid-001',
        'transaction_status' => 'pending',
        'signature_key' => buildMidtransSignature($providerOrderId, '201', $rawGrossAmount),
    ])->assertOk()->assertJsonPath('status', 'ignored_monotonic');

    $this->postJson($webhookUrl, [
        'order_id' => $providerOrderId,
        'status_code' => '202',
        'gross_amount' => $rawGrossAmount,
        'transaction_id' => 'tx-paid-001',
        'transaction_status' => 'expire',
        'signature_key' => buildMidtransSignature($providerOrderId, '202', $rawGrossAmount),
    ])->assertOk()->assertJsonPath('status', 'ignored_monotonic');

    expect($order->fresh()->status)->toBe(OrderStatus::Processing);
    expect($order->fresh()->payment_status)->toBe('paid');
    expect($product->fresh()->stock)->toBe(3);

    // 4. Second order: failure webhook restores stock strictly once; late settlement afterwards alerts Admin
    app(CartServiceInterface::class)->addItem($customer, null, $product->id, 1);

    $this->actingAs($customer)->post(route('checkout.store'), [
        'idempotency_key' => (string) Str::uuid(),
        'user_address_id' => $address->id,
        'shipping_method' => 'gosend:sameday',
        'payment_method' => 'online',
    ]);

    $secondOrder = Order::query()->where('user_id', $customer->id)->where('id', '!=', $order->id)->firstOrFail();
    expect($product->fresh()->stock)->toBe(2);

    $secondProviderOrderId = (string) $secondOrder->payment_reference;
    $secondRawGrossAmount = number_format($secondOrder->total_amount, 2, '.', '');

    $failurePayload = [
        'order_id' => $secondProviderOrderId,
        'status_code' => '202',
        'gross_amount' => $secondRawGrossAmount,
        'transaction_id' => 'tx-failed-002',
        'transaction_status' => 'failure',
        'signature_key' => buildMidtransSignature($secondProviderOrderId, '202', $secondRawGrossAmount),
    ];

    $this->postJson($webhookUrl, $failurePayload)->assertOk()->assertJsonPath('status', 'processed');
    $this->postJson($webhookUrl, $failurePayload)->assertOk()->assertJsonPath('status', 'ignored_duplicate');

    expect($secondOrder->fresh()->status)->toBe(OrderStatus::Cancelled);
    expect($secondOrder->fresh()->stock_restored_at)->not->toBeNull();
    expect($product->fresh()->stock)->toBe(3); // Restored strictly ONCE, never 4!

    // Late settlement after cancellation triggers urgent Admin notification
    $this->postJson($webhookUrl, [
        'order_id' => $secondProviderOrderId,
        'status_code' => '200',
        'gross_amount' => $secondRawGrossAmount,
        'transaction_id' => 'tx-late-002',
        'transaction_status' => 'settlement',
        'fraud_status' => 'accept',
        'payment_type' => 'qris',
        'signature_key' => buildMidtransSignature($secondProviderOrderId, '200', $secondRawGrossAmount),
    ])->assertOk()->assertJsonPath('status', 'late_settlement_alert');

    expect($secondOrder->fresh()->status)->toBe(OrderStatus::Cancelled);
    expect($admin->unreadNotifications()->count())->toBe(1);
});

test('customer cancelling pending online order cancels provider transaction and restores stock once', function (): void {
    $customer = User::factory()->create();
    $address = UserAddress::factory()->default()->create(['user_id' => $customer->id]);
    $product = Product::factory()->create(['price' => 25000, 'stock' => 4, 'is_active' => true]);

    app(CartServiceInterface::class)->addItem($customer, null, $product->id, 2);

    Http::fake([
        'https://app.sandbox.midtrans.com/snap/v1/transactions' => Http::response([
            'token' => 'snap-token-cancel-001',
            'redirect_url' => 'https://app.sandbox.midtrans.com/snap/v4/redirection/snap-token-cancel-001',
        ], 201),
        'https://api.sandbox.midtrans.com/v2/*/cancel' => Http::response([
            'status_code' => '200',
            'transaction_status' => 'cancel',
        ], 200),
    ]);

    $this->actingAs($customer)->post(route('checkout.store'), [
        'idempotency_key' => (string) Str::uuid(),
        'user_address_id' => $address->id,
        'shipping_method' => 'gosend:sameday',
        'payment_method' => 'online',
    ]);

    $order = Order::query()->where('user_id', $customer->id)->firstOrFail();
    expect($product->fresh()->stock)->toBe(2);

    $this->actingAs($customer)
        ->post(route('customer.orders.cancel', ['order' => $order->id]), [
            'reason' => 'Ingin ubah jumlah pesanan',
        ])
        ->assertRedirect();

    expect($order->fresh()->status)->toBe(OrderStatus::Cancelled);
    expect($order->fresh()->stock_restored_at)->not->toBeNull();
    expect($product->fresh()->stock)->toBe(4);

    Http::assertSent(fn (HttpClientRequest $request): bool => $request->url() === "https://api.sandbox.midtrans.com/v2/{$order->payment_reference}/cancel");
});

test('expire unpaid orders command releases zombie stock on 404 and settles missed webhook orders', function (): void {
    $customer = User::factory()->create();
    $address = UserAddress::factory()->default()->create(['user_id' => $customer->id]);
    $productA = Product::factory()->create(['price' => 20000, 'stock' => 5, 'is_active' => true]);
    $productB = Product::factory()->create(['price' => 25000, 'stock' => 5, 'is_active' => true]);

    Http::fake([
        'https://app.sandbox.midtrans.com/snap/v1/transactions' => Http::response([
            'token' => 'snap-token-cron',
            'redirect_url' => 'https://app.sandbox.midtrans.com/snap/v4/redirection/snap-token-cron',
        ], 201),
    ]);

    $cartService = app(CartServiceInterface::class);
    $cartService->addItem($customer, null, $productA->id, 2);
    $this->actingAs($customer)->post(route('checkout.store'), [
        'idempotency_key' => (string) Str::uuid(),
        'user_address_id' => $address->id,
        'shipping_method' => 'gosend:sameday',
        'payment_method' => 'online',
    ]);

    $zombieOrder = Order::query()->where('user_id', $customer->id)->latest('id')->firstOrFail();

    $cartService->addItem($customer, null, $productB->id, 1);
    $this->actingAs($customer)->post(route('checkout.store'), [
        'idempotency_key' => (string) Str::uuid(),
        'user_address_id' => $address->id,
        'shipping_method' => 'gosend:sameday',
        'payment_method' => 'online',
    ]);

    $missedWebhookOrder = Order::query()->where('user_id', $customer->id)->where('id', '!=', $zombieOrder->id)->firstOrFail();

    // Move both past 24-hour payment_due_at
    $zombieOrder->forceFill(['payment_due_at' => now()->subMinutes(10)])->save();
    $missedWebhookOrder->forceFill(['payment_due_at' => now()->subMinutes(10)])->save();

    Http::fake([
        "https://api.sandbox.midtrans.com/v2/{$zombieOrder->payment_reference}/status" => Http::response(['status_code' => '404'], 404),
        "https://api.sandbox.midtrans.com/v2/{$zombieOrder->payment_reference}/expire" => Http::response(['status_code' => '404'], 404),
        "https://api.sandbox.midtrans.com/v2/{$missedWebhookOrder->payment_reference}/status" => Http::response([
            'order_id' => $missedWebhookOrder->payment_reference,
            'status_code' => '200',
            'gross_amount' => number_format($missedWebhookOrder->total_amount, 2, '.', ''),
            'transaction_id' => 'tx-recovered-cron',
            'transaction_status' => 'settlement',
            'fraud_status' => 'accept',
            'payment_type' => 'qris',
        ], 200),
    ]);

    $this->artisan('orders:expire-unpaid')->assertSuccessful();

    expect($zombieOrder->fresh()->status)->toBe(OrderStatus::Cancelled);
    expect($zombieOrder->fresh()->payment_status)->toBe(PaymentAttemptStatus::Expired->value);
    expect($zombieOrder->fresh()->stock_restored_at)->not->toBeNull();
    expect($productA->fresh()->stock)->toBe(5);

    expect($missedWebhookOrder->fresh()->status)->toBe(OrderStatus::Processing);
    expect($missedWebhookOrder->fresh()->payment_status)->toBe('paid');
    expect($productB->fresh()->stock)->toBe(4);
});

test('midtrans gateway blocks legacy sandbox keys in production mode', function (): void {
    config([
        'payment.drivers.midtrans.is_production' => true,
        'payment.drivers.midtrans.server_key' => 'SB-Mid-server-SandboxKeyAccidentallyUsed',
        'payment.drivers.midtrans.client_key' => 'SB-Mid-client-SandboxKeyAccidentallyUsed',
    ]);

    Http::fake();

    $gateway = app(PaymentGatewayManager::class)->driver('midtrans');

    expect(fn () => $gateway->createPaymentSession(buildSampleCheckoutPayload()))
        ->toThrow(PaymentGatewayException::class);

    Http::assertNothingSent();
});

test('midtrans gateway allows modern multiple-server-key sandbox format without SB prefix and omits credit_card secure for non-card enabled_payments', function (): void {
    config([
        'payment.drivers.midtrans.is_production' => false,
        'payment.drivers.midtrans.server_key' => 'Mid-server-ModernSandboxKey',
        'payment.drivers.midtrans.client_key' => 'Mid-client-ModernSandboxKey',
        'payment.drivers.midtrans.enabled_payments' => ['qris', 'gopay'],
    ]);

    Http::fake([
        'https://app.sandbox.midtrans.com/snap/v1/transactions' => Http::response([
            'token' => 'snap-token-modern-sandbox',
            'redirect_url' => 'https://app.sandbox.midtrans.com/snap/v4/redirection/snap-token-modern-sandbox',
        ], 201),
    ]);

    $gateway = app(PaymentGatewayManager::class)->driver('midtrans');
    $session = $gateway->createPaymentSession(buildSampleCheckoutPayload('KSM-TEST-2'));

    expect($session->clientToken)->toBe('snap-token-modern-sandbox');

    Http::assertSent(function (HttpClientRequest $request): bool {
        $data = $request->data();

        return ($data['enabled_payments'] ?? []) === ['qris', 'gopay']
            && ! array_key_exists('credit_card', $data);
    });
});

test('midtrans gateway verifies notification signature using signature secret key when configured', function (): void {
    config([
        'payment.drivers.midtrans.server_key' => 'Mid-server-PrimaryKey',
        'payment.drivers.midtrans.signature_secret_key' => 'Mid-signature-SecretKey123',
    ]);

    /** @var MidtransGateway $gateway */
    $gateway = app(PaymentGatewayManager::class)->driver('midtrans');

    $validWithSignatureKey = buildMidtransSignature('KSM-SIG-1', '200', '50000.00', 'Mid-signature-SecretKey123');
    $invalidWithServerKey = buildMidtransSignature('KSM-SIG-1', '200', '50000.00', 'Mid-server-PrimaryKey');

    expect($gateway->verifyNotificationSignature('KSM-SIG-1', '200', '50000.00', $validWithSignatureKey))->toBeTrue();
    expect($gateway->verifyNotificationSignature('KSM-SIG-1', '200', '50000.00', $invalidWithServerKey))->toBeFalse();
});

test('midtrans gateway logs diagnostic hint for 401 unauthorized and 403 forbidden responses', function (): void {
    Http::fake([
        'https://app.sandbox.midtrans.com/snap/v1/transactions' => Http::response([
            'error' => 'Unauthorized',
        ], 401),
        'https://api.sandbox.midtrans.com/v2/*/status' => Http::response([
            'error' => 'Forbidden',
        ], 403),
    ]);

    Log::spy();

    $gateway = app(PaymentGatewayManager::class)->driver('midtrans');

    expect(fn () => $gateway->createPaymentSession(buildSampleCheckoutPayload('KSM-401-1')))
        ->toThrow(
            PaymentGatewayException::class,
            'Layanan pembayaran belum dapat menyiapkan transaksi saat ini. Silakan coba lagi beberapa saat.',
        );

    expect(fn () => $gateway->getPaymentStatus('KSM-403-1'))
        ->toThrow(
            PaymentGatewayException::class,
            'Gagal memeriksa status pembayaran saat ini. Silakan coba lagi.',
        );

    Log::shouldHaveReceived('warning')
        ->with('Midtrans Snap transaction creation failed.', Mockery::on(
            static fn (array $context): bool => ($context['order_id'] ?? null) === 'KSM-401-1'
                && ($context['status'] ?? null) === 401
                && ($context['error'] ?? null) === 'Unauthorized'
                && is_string($context['hint'] ?? null)
                && str_contains($context['hint'], 'autentikasi')
                && ($context['environment'] ?? null) === 'sandbox',
        ))
        ->once();

    Log::shouldHaveReceived('warning')
        ->with('Midtrans status check returned non-success response.', Mockery::on(
            static fn (array $context): bool => ($context['provider_order_id'] ?? null) === 'KSM-403-1'
                && ($context['status'] ?? null) === 403
                && ($context['error'] ?? null) === 'Forbidden'
                && is_string($context['hint'] ?? null)
                && str_contains($context['hint'], 'Permissions')
                && ($context['environment'] ?? null) === 'sandbox',
        ))
        ->once();
});
