<?php

use App\Contracts\Cart\CartServiceInterface;
use App\Contracts\Payment\CheckoutServiceInterface;
use App\Enums\Order\OrderStatus;
use App\Enums\Payment\PaymentAttemptStatus;
use App\Models\Order\Order;
use App\Models\Payment\PaymentAttempt;
use App\Models\Payment\PaymentWebhookLog;
use App\Models\Product\Product;
use App\Models\User;
use App\Models\UserAddress;
use App\Services\Payment\Doku\DokuSignatureService;
use App\Services\Payment\Drivers\DokuGateway;
use App\Services\Payment\PaymentGatewayManager;
use Illuminate\Http\Client\Request as HttpClientRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

function configureDokuSandbox(): void
{
    config([
        'payment.default' => 'doku',
        'payment.drivers.doku.client_id' => 'BRN-TEST-0001',
        'payment.drivers.doku.secret_key' => 'SK-TEST-SECRET-KEY',
        'payment.drivers.doku.is_production' => false,
        'payment.drivers.doku.base_url' => 'https://api-sandbox.doku.com',
        'payment.drivers.doku.checkout_js_url' => 'https://sandbox.doku.com/jokul-checkout-js/v1/jokul-checkout-1.0.0.js',
        'payment.drivers.doku.notification_path' => '/api/webhooks/payments/doku',
        'payment.drivers.doku.replay_ttl_seconds' => 86400,
        'payment.drivers.doku.enabled_payments' => [],
    ]);
}

test('gateway manager resolves doku driver and exposes safe popup modal frontend config', function (): void {
    configureDokuSandbox();

    $manager = app(PaymentGatewayManager::class);
    $driver = $manager->driver();

    expect($driver)->toBeInstanceOf(DokuGateway::class);

    $frontendConfig = $driver->frontendConfig();

    expect($frontendConfig)->toMatchArray([
        'driver' => 'doku',
        'label' => 'DOKU',
        'displayMode' => 'popup',
        'configured' => true,
        'isProduction' => false,
        'isSimulated' => false,
        'clientKey' => null,
        'scriptUrl' => null,
    ]);
    expect(json_encode($frontendConfig))->not->toContain('SK-TEST-SECRET-KEY');
});

test('doku checkout creates signed payment session and renders popup payment page', function (): void {
    configureDokuSandbox();

    $customer = User::factory()->create();
    $address = UserAddress::factory()->default()->create(['user_id' => $customer->id]);
    $product = Product::factory()->create([
        'name' => 'Dimsum Ayam Kossuma',
        'price' => 35000,
        'stock' => 10,
        'is_active' => true,
    ]);

    Http::fake([
        'https://api-sandbox.doku.com/checkout/v1/payment' => Http::response([
            'message' => ['SUCCESS'],
            'response' => [
                'order' => [
                    'amount' => '36000',
                    'invoice_number' => 'KS-TEST-1',
                    'currency' => 'IDR',
                    'session_id' => 'doku-session-123',
                ],
                'payment' => [
                    'payment_due_date' => 1440,
                    'token_id' => 'doku-token-xyz',
                    'url' => 'https://sandbox.doku.com/checkout-link-v2/doku-token-xyz',
                    'expired_date' => '20261220140000',
                ],
                'headers' => [
                    'request_id' => 'req-echoed-001',
                ],
            ],
        ], 200),
    ]);

    app(CartServiceInterface::class)->addItem($customer, null, $product->id, 1);

    $this->actingAs($customer)
        ->post(route('checkout.store'), [
            'idempotency_key' => (string) Str::uuid(),
            'user_address_id' => $address->id,
            'shipping_method' => 'pickup:store',
            'payment_method' => 'online',
        ])
        ->assertRedirect();

    $order = Order::query()->where('user_id', $customer->id)->latest('id')->firstOrFail();

    expect($order->payment_provider)->toBe('doku');
    expect($order->status)->toBe(OrderStatus::PendingPayment);

    $this->get(route('checkout.payment.show', ['order' => $order->id]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('customer/payment/index')
            ->where('payment.provider', 'doku')
            ->where('payment.displayMode', 'popup')
            ->where('payment.clientToken', 'doku-token-xyz')
            ->where('payment.redirectUrl', 'https://sandbox.doku.com/checkout-link-v2/doku-token-xyz')
            ->where('payment.canPay', true)
            ->where('paymentGateway.scriptUrl', null));

    $signatureService = app(DokuSignatureService::class);

    Http::assertSent(function (HttpClientRequest $request) use ($signatureService, $order): bool {
        if ($request->url() !== 'https://api-sandbox.doku.com/checkout/v1/payment') {
            return false;
        }

        $clientId = $request->header('Client-Id')[0] ?? '';
        $requestId = $request->header('Request-Id')[0] ?? '';
        $timestamp = $request->header('Request-Timestamp')[0] ?? '';
        $signature = $request->header('Signature')[0] ?? '';
        $rawBody = $request->body();

        $expectedSignature = $signatureService->buildPostSignature(
            'BRN-TEST-0001',
            'SK-TEST-SECRET-KEY',
            $requestId,
            $timestamp,
            '/checkout/v1/payment',
            $rawBody,
        );

        $decoded = json_decode($rawBody, true);

        return $clientId === 'BRN-TEST-0001'
            && $signature === $expectedSignature
            && ($decoded['order']['amount'] ?? null) === $order->total_amount
            && ($decoded['order']['auto_redirect'] ?? null) === true
            && ($decoded['order']['currency'] ?? null) === 'IDR';
    });
});

test('doku status sync sends signed GET request without digest and marks order paid', function (): void {
    configureDokuSandbox();

    $customer = User::factory()->create();
    $address = UserAddress::factory()->default()->create(['user_id' => $customer->id]);
    $product = Product::factory()->create([
        'name' => 'Baso Aci Kossuma',
        'price' => 25000,
        'stock' => 5,
        'is_active' => true,
    ]);

    Http::fake([
        'https://api-sandbox.doku.com/checkout/v1/payment' => Http::response([
            'message' => ['SUCCESS'],
            'response' => [
                'order' => ['session_id' => 'sess-sync-1'],
                'payment' => [
                    'token_id' => 'tok-sync-1',
                    'url' => 'https://sandbox.doku.com/checkout-link-v2/tok-sync-1',
                ],
                'headers' => ['request_id' => 'req-sync-orig'],
            ],
        ], 200),
        'https://api-sandbox.doku.com/orders/v1/status/*' => Http::response([
            'service' => ['id' => 'VIRTUAL_ACCOUNT'],
            'acquirer' => ['id' => 'BCA'],
            'channel' => ['id' => 'VIRTUAL_ACCOUNT_BCA'],
            'order' => [
                'invoice_number' => 'OVERRIDE-IGNORED',
                'amount' => 26000,
                'status' => 'ORDER_GENERATED',
            ],
            'transaction' => [
                'status' => 'SUCCESS',
                'date' => '2026-12-19T07:30:00Z',
                'original_request_id' => 'req-sync-orig',
            ],
        ], 200),
    ]);

    app(CartServiceInterface::class)->addItem($customer, null, $product->id, 1);

    $this->actingAs($customer)
        ->post(route('checkout.store'), [
            'idempotency_key' => (string) Str::uuid(),
            'user_address_id' => $address->id,
            'shipping_method' => 'pickup:store',
            'payment_method' => 'online',
        ])
        ->assertRedirect();

    $order = Order::query()->where('user_id', $customer->id)->latest('id')->firstOrFail();
    $attempt = $order->latestPaymentAttempt()->firstOrFail();

    $this->post(route('checkout.payment.sync', ['order' => $order->id]))
        ->assertRedirect(route('checkout.payment.show', ['order' => $order->id]));

    $order->refresh();

    expect($order->status)->toBe(OrderStatus::Processing);
    expect($order->payment_status)->toBe('paid');
    expect($order->payment_channel)->toBe('BCA Virtual Account');
    expect($order->paid_at)->not->toBeNull();

    $signatureService = app(DokuSignatureService::class);

    Http::assertSent(function (HttpClientRequest $request) use ($signatureService, $attempt): bool {
        $expectedPath = '/orders/v1/status/'.rawurlencode($attempt->provider_order_id);

        if ($request->url() !== 'https://api-sandbox.doku.com'.$expectedPath) {
            return false;
        }

        $requestId = $request->header('Request-Id')[0] ?? '';
        $timestamp = $request->header('Request-Timestamp')[0] ?? '';
        $signature = $request->header('Signature')[0] ?? '';

        $expectedSignature = $signatureService->buildGetSignature(
            'BRN-TEST-0001',
            'SK-TEST-SECRET-KEY',
            $requestId,
            $timestamp,
            $expectedPath,
        );

        return $request->method() === 'GET' && $signature === $expectedSignature;
    });
});

test('doku webhook verifies signature, updates order, acknowledges with 2000000, and guards against replay', function (): void {
    configureDokuSandbox();

    $customer = User::factory()->create();
    $address = UserAddress::factory()->default()->create(['user_id' => $customer->id]);
    $product = Product::factory()->create([
        'name' => 'Risol Mayo Frozen',
        'price' => 40000,
        'stock' => 6,
        'is_active' => true,
    ]);

    Http::fake([
        'https://api-sandbox.doku.com/checkout/v1/payment' => Http::response([
            'message' => ['SUCCESS'],
            'response' => [
                'order' => ['session_id' => 'sess-wh-1'],
                'payment' => [
                    'token_id' => 'tok-wh-1',
                    'url' => 'https://sandbox.doku.com/checkout-link-v2/tok-wh-1',
                ],
                'headers' => ['request_id' => 'req-wh-orig'],
            ],
        ], 200),
    ]);

    app(CartServiceInterface::class)->addItem($customer, null, $product->id, 1);

    $this->actingAs($customer)
        ->post(route('checkout.store'), [
            'idempotency_key' => (string) Str::uuid(),
            'user_address_id' => $address->id,
            'shipping_method' => 'pickup:store',
            'payment_method' => 'online',
        ])
        ->assertRedirect();

    $order = Order::query()->where('user_id', $customer->id)->latest('id')->firstOrFail();
    $attempt = $order->latestPaymentAttempt()->firstOrFail();

    $notificationPayload = [
        'service' => ['id' => 'QRIS'],
        'acquirer' => ['id' => 'DOKU'],
        'channel' => ['id' => 'QRIS'],
        'order' => [
            'invoice_number' => $attempt->provider_order_id,
            'amount' => $order->total_amount,
        ],
        'transaction' => [
            'status' => 'SUCCESS',
            'date' => '2026-12-19T07:35:00Z',
            'original_request_id' => 'req-wh-orig',
        ],
    ];

    $rawBody = json_encode($notificationPayload, JSON_THROW_ON_ERROR);
    $requestId = 'doku-notif-'.Str::uuid();
    $timestamp = gmdate('Y-m-d\TH:i:s\Z');
    $signature = app(DokuSignatureService::class)->buildPostSignature(
        'BRN-TEST-0001',
        'SK-TEST-SECRET-KEY',
        $requestId,
        $timestamp,
        '/api/webhooks/payments/doku',
        $rawBody,
    );

    $headers = [
        'Client-Id' => 'BRN-TEST-0001',
        'Request-Id' => $requestId,
        'Request-Timestamp' => $timestamp,
        'Signature' => $signature,
        'Content-Type' => 'application/json',
        'Accept' => 'application/json',
    ];

    $webhookUrl = route('webhooks.payments', ['provider' => 'doku']);

    $this->call('POST', $webhookUrl, [], [], [], transformHeadersToServerVars($headers), $rawBody)
        ->assertOk()
        ->assertExactJson([
            'responseCode' => '2000000',
            'responseMessage' => 'Successful',
        ]);

    $order->refresh();

    expect($order->status)->toBe(OrderStatus::Processing);
    expect($order->payment_status)->toBe('paid');
    expect($order->payment_channel)->toBe('QRIS');

    $this->call('POST', $webhookUrl, [], [], [], transformHeadersToServerVars($headers), $rawBody)
        ->assertOk()
        ->assertExactJson([
            'responseCode' => '2000000',
            'responseMessage' => 'Successful',
        ]);

    expect(PaymentWebhookLog::query()
        ->where('provider', 'doku')
        ->where('processing_result', 'replayed')
        ->count())->toBe(1);
});

test('doku webhook rejects missing headers with 400 and invalid signature or wrong client id with 403', function (): void {
    configureDokuSandbox();

    $webhookUrl = route('webhooks.payments', ['provider' => 'doku']);
    $rawBody = json_encode([
        'order' => ['invoice_number' => 'KS-INVALID-1', 'amount' => 10000],
        'transaction' => ['status' => 'SUCCESS'],
    ], JSON_THROW_ON_ERROR);

    $this->call('POST', $webhookUrl, [], [], [], transformHeadersToServerVars([
        'Content-Type' => 'application/json',
        'Accept' => 'application/json',
    ]), $rawBody)
        ->assertStatus(400);

    $this->call('POST', $webhookUrl, [], [], [], transformHeadersToServerVars([
        'Client-Id' => 'BRN-WRONG-CLIENT',
        'Request-Id' => (string) Str::uuid(),
        'Request-Timestamp' => gmdate('Y-m-d\TH:i:s\Z'),
        'Signature' => 'HMACSHA256=invalid-signature',
        'Content-Type' => 'application/json',
        'Accept' => 'application/json',
    ]), $rawBody)
        ->assertStatus(403);

    $this->call('POST', $webhookUrl, [], [], [], transformHeadersToServerVars([
        'Client-Id' => 'BRN-TEST-0001',
        'Request-Id' => (string) Str::uuid(),
        'Request-Timestamp' => gmdate('Y-m-d\TH:i:s\Z'),
        'Signature' => 'HMACSHA256=tampered-signature',
        'Content-Type' => 'application/json',
        'Accept' => 'application/json',
    ]), $rawBody)
        ->assertStatus(403);
});

test('doku checkout ignores FAILED notification for channel retry and cancels with restock on EXPIRED', function (): void {
    configureDokuSandbox();

    $customer = User::factory()->create();
    $address = UserAddress::factory()->default()->create(['user_id' => $customer->id]);
    $product = Product::factory()->create([
        'name' => 'Pempek Lenjer',
        'price' => 20000,
        'stock' => 5,
        'is_active' => true,
    ]);

    Http::fake([
        'https://api-sandbox.doku.com/checkout/v1/payment' => Http::response([
            'message' => ['SUCCESS'],
            'response' => [
                'order' => ['session_id' => 'sess-exp-1'],
                'payment' => [
                    'token_id' => 'tok-exp-1',
                    'url' => 'https://sandbox.doku.com/checkout-link-v2/tok-exp-1',
                ],
                'headers' => ['request_id' => 'req-exp-orig'],
            ],
        ], 200),
    ]);

    app(CartServiceInterface::class)->addItem($customer, null, $product->id, 2);

    $this->actingAs($customer)
        ->post(route('checkout.store'), [
            'idempotency_key' => (string) Str::uuid(),
            'user_address_id' => $address->id,
            'shipping_method' => 'pickup:store',
            'payment_method' => 'online',
        ])
        ->assertRedirect();

    $order = Order::query()->where('user_id', $customer->id)->latest('id')->firstOrFail();
    $attempt = $order->latestPaymentAttempt()->firstOrFail();
    $webhookUrl = route('webhooks.payments', ['provider' => 'doku']);
    $signatureService = app(DokuSignatureService::class);

    expect($product->fresh()->stock)->toBe(3);

    $failedBody = json_encode([
        'order' => ['invoice_number' => $attempt->provider_order_id, 'amount' => $order->total_amount],
        'transaction' => ['status' => 'FAILED', 'original_request_id' => 'req-exp-orig'],
    ], JSON_THROW_ON_ERROR);
    $failedReqId = (string) Str::uuid();
    $failedTs = gmdate('Y-m-d\TH:i:s\Z');

    $this->call('POST', $webhookUrl, [], [], [], transformHeadersToServerVars([
        'Client-Id' => 'BRN-TEST-0001',
        'Request-Id' => $failedReqId,
        'Request-Timestamp' => $failedTs,
        'Signature' => $signatureService->buildPostSignature('BRN-TEST-0001', 'SK-TEST-SECRET-KEY', $failedReqId, $failedTs, '/api/webhooks/payments/doku', $failedBody),
        'Content-Type' => 'application/json',
        'Accept' => 'application/json',
    ]), $failedBody)->assertOk();

    $order->refresh();
    expect($order->status)->toBe(OrderStatus::PendingPayment);
    expect($product->fresh()->stock)->toBe(3);

    $expiredBody = json_encode([
        'order' => ['invoice_number' => $attempt->provider_order_id, 'amount' => $order->total_amount, 'status' => 'ORDER_EXPIRED'],
        'transaction' => ['status' => 'EXPIRED', 'original_request_id' => 'req-exp-orig'],
    ], JSON_THROW_ON_ERROR);
    $expiredReqId = (string) Str::uuid();
    $expiredTs = gmdate('Y-m-d\TH:i:s\Z');

    $this->call('POST', $webhookUrl, [], [], [], transformHeadersToServerVars([
        'Client-Id' => 'BRN-TEST-0001',
        'Request-Id' => $expiredReqId,
        'Request-Timestamp' => $expiredTs,
        'Signature' => $signatureService->buildPostSignature('BRN-TEST-0001', 'SK-TEST-SECRET-KEY', $expiredReqId, $expiredTs, '/api/webhooks/payments/doku', $expiredBody),
        'Content-Type' => 'application/json',
        'Accept' => 'application/json',
    ]), $expiredBody)->assertOk();

    $order->refresh();
    expect($order->status)->toBe(OrderStatus::Cancelled);
    expect($order->payment_status)->toBe(PaymentAttemptStatus::Expired->value);
    expect($order->stock_restored_at)->not->toBeNull();
    expect($product->fresh()->stock)->toBe(5);
});

test('doku cancel order sends signed POST with nested payment.original_request_id', function (): void {
    configureDokuSandbox();

    $customer = User::factory()->create();
    $address = UserAddress::factory()->default()->create(['user_id' => $customer->id]);
    $product = Product::factory()->create([
        'name' => 'Tekwan Frozen',
        'price' => 30000,
        'stock' => 4,
        'is_active' => true,
    ]);

    Http::fake([
        'https://api-sandbox.doku.com/checkout/v1/payment' => Http::response([
            'message' => ['SUCCESS'],
            'response' => [
                'order' => ['session_id' => 'sess-cancel-1'],
                'payment' => [
                    'token_id' => 'tok-cancel-1',
                    'url' => 'https://sandbox.doku.com/checkout-link-v2/tok-cancel-1',
                ],
                'headers' => ['request_id' => 'req-cancel-orig-99'],
            ],
        ], 200),
        'https://api-sandbox.doku.com/checkout/v3/cancellations' => Http::response([
            'message' => ['SUCCESS'],
        ], 200),
    ]);

    app(CartServiceInterface::class)->addItem($customer, null, $product->id, 1);

    $this->actingAs($customer)
        ->post(route('checkout.store'), [
            'idempotency_key' => (string) Str::uuid(),
            'user_address_id' => $address->id,
            'shipping_method' => 'pickup:store',
            'payment_method' => 'online',
        ])
        ->assertRedirect();

    $order = Order::query()->where('user_id', $customer->id)->latest('id')->firstOrFail();
    $attempt = $order->latestPaymentAttempt()->firstOrFail();

    expect($attempt)->toBeInstanceOf(PaymentAttempt::class);

    app(CheckoutServiceInterface::class)->cancelProviderTransactionIfPresent($order);

    Http::assertSent(function (HttpClientRequest $request) use ($attempt): bool {
        if ($request->url() !== 'https://api-sandbox.doku.com/checkout/v3/cancellations') {
            return false;
        }

        $decoded = json_decode($request->body(), true);

        return ($decoded['order']['invoice_number'] ?? null) === $attempt->provider_order_id
            && ($decoded['payment']['original_request_id'] ?? null) === 'req-cancel-orig-99'
            && is_string($decoded['note'] ?? null)
            && $decoded['note'] !== '';
    });
});

test('checkout locks DOKU modal to the single selected payment channel and flashes autoOpenPayment', function (): void {
    configureDokuSandbox();

    $customer = User::factory()->create();
    $address = UserAddress::factory()->default()->create(['user_id' => $customer->id]);
    $product = Product::factory()->create([
        'name' => 'Siomay Ikan Kossuma',
        'price' => 30000,
        'stock' => 10,
        'is_active' => true,
    ]);

    Http::fake([
        'https://api-sandbox.doku.com/checkout/v1/payment' => Http::response([
            'message' => ['SUCCESS'],
            'response' => [
                'order' => ['session_id' => 'sess-qris-1'],
                'payment' => [
                    'token_id' => 'tok-qris-1',
                    'url' => 'https://staging.doku.com/checkout-link-v2/tok-qris-1',
                ],
                'headers' => ['request_id' => 'req-qris-1'],
            ],
        ], 200),
    ]);

    app(CartServiceInterface::class)->addItem($customer, null, $product->id, 1);

    $response = $this->actingAs($customer)
        ->post(route('checkout.store'), [
            'idempotency_key' => (string) Str::uuid(),
            'user_address_id' => $address->id,
            'shipping_method' => 'pickup:store',
            'payment_method' => 'online',
            'payment_channel' => 'qris',
        ]);

    $order = Order::query()->where('user_id', $customer->id)->latest('id')->firstOrFail();

    $response->assertRedirect(route('checkout.payment.show', ['order' => $order->id]));
    expect($order->payment_channel)->toBe('QRIS');

    $this->get(route('checkout.payment.show', ['order' => $order->id]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('customer/payment/index')
            ->where('autoOpenPayment', true)
            ->where('order.paymentChannel', 'QRIS')
            ->where('payment.selectedChannelCode', 'qris')
            ->has('paymentChannels', 10));

    Http::assertSent(function (HttpClientRequest $request): bool {
        if ($request->url() !== 'https://api-sandbox.doku.com/checkout/v1/payment') {
            return false;
        }

        $decoded = json_decode($request->body(), true);

        return ($decoded['payment']['payment_method_types'] ?? null) === ['QRIS'];
    });
});

test('customer can switch payment channel on pending order and lock new DOKU attempt to new channel', function (): void {
    configureDokuSandbox();

    $customer = User::factory()->create();
    $address = UserAddress::factory()->default()->create(['user_id' => $customer->id]);
    $product = Product::factory()->create([
        'name' => 'Cireng Rujak Frozen',
        'price' => 25000,
        'stock' => 8,
        'is_active' => true,
    ]);

    Http::fake([
        'https://api-sandbox.doku.com/checkout/v1/payment' => Http::sequence()
            ->push([
                'message' => ['SUCCESS'],
                'response' => [
                    'order' => ['session_id' => 'sess-qris-initial'],
                    'payment' => [
                        'token_id' => 'tok-qris-initial',
                        'url' => 'https://staging.doku.com/checkout-link-v2/tok-qris-initial',
                    ],
                    'headers' => ['request_id' => 'req-qris-initial'],
                ],
            ], 200)
            ->push([
                'message' => ['SUCCESS'],
                'response' => [
                    'order' => ['session_id' => 'sess-bca-switched'],
                    'payment' => [
                        'token_id' => 'tok-bca-switched',
                        'url' => 'https://staging.doku.com/checkout-link-v2/tok-bca-switched',
                    ],
                    'headers' => ['request_id' => 'req-bca-switched'],
                ],
            ], 200),
        'https://api-sandbox.doku.com/orders/v1/status/*' => Http::response([
            'order' => ['status' => 'ORDER_GENERATED'],
            'transaction' => ['status' => 'PENDING'],
        ], 200),
    ]);

    app(CartServiceInterface::class)->addItem($customer, null, $product->id, 1);

    $this->actingAs($customer)
        ->post(route('checkout.store'), [
            'idempotency_key' => (string) Str::uuid(),
            'user_address_id' => $address->id,
            'shipping_method' => 'pickup:store',
            'payment_method' => 'online',
            'payment_channel' => 'qris',
        ])
        ->assertRedirect();

    $order = Order::query()->where('user_id', $customer->id)->latest('id')->firstOrFail();

    $this->actingAs($customer)
        ->post(route('checkout.payment.retry', ['order' => $order->id]), [
            'payment_channel' => 'va_bca',
        ])
        ->assertRedirect(route('checkout.payment.show', ['order' => $order->id]));

    $order->refresh();

    expect($order->payment_channel)->toBe('BCA Virtual Account');
    expect($order->paymentAttempts()->count())->toBe(2);

    $latestAttempt = $order->latestPaymentAttempt()->firstOrFail();

    expect($latestAttempt->redirect_url)->toBe('https://staging.doku.com/checkout-link-v2/tok-bca-switched');

    Http::assertSent(function (HttpClientRequest $request): bool {
        if ($request->url() !== 'https://api-sandbox.doku.com/checkout/v1/payment') {
            return false;
        }

        $decoded = json_decode($request->body(), true);

        return ($decoded['payment']['payment_method_types'] ?? null) === ['VIRTUAL_ACCOUNT_BCA'];
    });
});

test('inactive DOKU payment channel surfaces clear Indonesian error and keeps switchable channels available', function (): void {
    configureDokuSandbox();

    $customer = User::factory()->create();
    $address = UserAddress::factory()->default()->create(['user_id' => $customer->id]);
    $product = Product::factory()->create([
        'name' => 'Batagor Frozen Kossuma',
        'price' => 28000,
        'stock' => 5,
        'is_active' => true,
    ]);

    Http::fake([
        'https://api-sandbox.doku.com/checkout/v1/payment' => Http::response([
            'message' => ['PAYMENT CHANNEL IS INACTIVE'],
        ], 400),
    ]);

    app(CartServiceInterface::class)->addItem($customer, null, $product->id, 1);

    $this->actingAs($customer)
        ->post(route('checkout.store'), [
            'idempotency_key' => (string) Str::uuid(),
            'user_address_id' => $address->id,
            'shipping_method' => 'pickup:store',
            'payment_method' => 'online',
            'payment_channel' => 'qris',
        ])
        ->assertRedirect();

    $order = Order::query()->where('user_id', $customer->id)->latest('id')->firstOrFail();

    $this->actingAs($customer)
        ->get(route('checkout.payment.show', ['order' => $order->id]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('customer/payment/index')
            ->where('payment.canPay', false)
            ->where('payment.canRetry', true)
            ->where('payment.failureReason', 'Kanal pembayaran yang dipilih belum aktif pada layanan pembayaran. Silakan pilih metode pembayaran lainnya.')
            ->has('paymentChannels', 10));
});

test('resuming pending payment from Daftar Pembelian reuses existing session with continuous countdown and auto-opens modal', function (): void {
    configureDokuSandbox();

    $customer = User::factory()->create();
    $address = UserAddress::factory()->default()->create(['user_id' => $customer->id]);
    $product = Product::factory()->create([
        'name' => 'Pempek Adaan',
        'price' => 32000,
        'stock' => 7,
        'is_active' => true,
    ]);

    Http::fake([
        'https://api-sandbox.doku.com/checkout/v1/payment' => Http::response([
            'message' => ['SUCCESS'],
            'response' => [
                'order' => ['session_id' => 'sess-resume-1'],
                'payment' => [
                    'token_id' => 'tok-resume-1',
                    'url' => 'https://staging.doku.com/checkout-link-v2/tok-resume-1',
                ],
                'headers' => ['request_id' => 'req-resume-1'],
            ],
        ], 200),
    ]);

    app(CartServiceInterface::class)->addItem($customer, null, $product->id, 1);

    $this->actingAs($customer)
        ->post(route('checkout.store'), [
            'idempotency_key' => (string) Str::uuid(),
            'user_address_id' => $address->id,
            'shipping_method' => 'pickup:store',
            'payment_method' => 'online',
            'payment_channel' => 'va_bca',
        ])
        ->assertRedirect();

    $order = Order::query()->where('user_id', $customer->id)->latest('id')->firstOrFail();
    $initialSeconds = (int) now()->diffInSeconds($order->payment_due_at, false);

    $this->travel(10)->minutes();

    $this->actingAs($customer)
        ->get(route('customer.orders.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('orders.data.0.id', $order->id)
            ->where('orders.data.0.paymentChannel', 'BCA Virtual Account')
            ->where('orders.data.0.actions.canPay', true)
            ->where('orders.data.0.paymentDueAt', $order->payment_due_at?->toIso8601String())
            ->where('orders.data.0.secondsRemaining', fn (int $remaining): bool => $remaining > 0 && $remaining <= ($initialSeconds - 590)));

    $this->actingAs($customer)
        ->get(route('checkout.payment.show', ['order' => $order->id, 'pay' => '1']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('customer/payment/index')
            ->where('autoOpenPayment', true)
            ->where('payment.redirectUrl', 'https://staging.doku.com/checkout-link-v2/tok-resume-1')
            ->where('payment.canPay', true)
            ->where('order.secondsRemaining', fn (int $remaining): bool => $remaining > 0 && $remaining <= ($initialSeconds - 590)));

    expect($order->paymentAttempts()->count())->toBe(1);
    $dokuRequests = Http::recorded(
        static fn (HttpClientRequest $request): bool => str_starts_with($request->url(), 'https://api-sandbox.doku.com'),
    );
    expect($dokuRequests)->toHaveCount(1);
});

/**
 * @param  array<string, string>  $headers
 * @return array<string, string>
 */
function transformHeadersToServerVars(array $headers): array
{
    $server = [];

    foreach ($headers as $name => $value) {
        $normalized = strtoupper(str_replace('-', '_', $name));

        if (in_array($normalized, ['CONTENT_TYPE', 'CONTENT_LENGTH'], true)) {
            $server[$normalized] = $value;
        } else {
            $server['HTTP_'.$normalized] = $value;
        }
    }

    return $server;
}
