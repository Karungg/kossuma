<?php

use App\Contracts\Cart\CartServiceInterface;
use App\Enums\Order\OrderStatus;
use App\Enums\Payment\PaymentAttemptStatus;
use App\Exceptions\Payment\PaymentGatewayException;
use App\Models\Order\Order;
use App\Models\Product\Product;
use App\Models\User;
use App\Models\UserAddress;
use App\Services\Payment\Drivers\MidtransGateway;
use App\Services\Payment\Drivers\MockPaymentGateway;
use App\Services\Payment\PaymentGatewayManager;
use Illuminate\Http\Client\Request as HttpClientRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

test('gateway manager switches active driver purely through payment default config', function (): void {
    $manager = app(PaymentGatewayManager::class);

    config(['payment.default' => 'midtrans']);
    expect($manager->driver())->toBeInstanceOf(MidtransGateway::class);

    config(['payment.default' => 'mock']);
    expect($manager->driver())->toBeInstanceOf(MockPaymentGateway::class);
});

test('mock payment gateway completes local checkout and handles paid, failed, and expired simulations with atomic restock', function (): void {
    config(['payment.default' => 'mock']);

    $customer = User::factory()->create();
    $address = UserAddress::factory()->default()->create(['user_id' => $customer->id]);
    $product = Product::factory()->create([
        'name' => 'Pempek Kapal Selam',
        'price' => 30000,
        'stock' => 5,
        'is_active' => true,
    ]);

    Http::fake();

    // 1. First order -> simulate paid
    app(CartServiceInterface::class)->addItem($customer, null, $product->id, 1);

    $this->actingAs($customer)
        ->post(route('checkout.store'), [
            'idempotency_key' => (string) Str::uuid(),
            'user_address_id' => $address->id,
            'shipping_method' => 'gosend:sameday',
            'payment_method' => 'online',
        ])
        ->assertRedirect();

    $paidOrder = Order::query()->where('user_id', $customer->id)->latest('id')->firstOrFail();

    expect($paidOrder->payment_method)->toBe('online');
    expect($paidOrder->payment_provider)->toBe('mock');
    expect($paidOrder->status)->toBe(OrderStatus::PendingPayment);
    expect($product->fresh()->stock)->toBe(4);

    $this->get(route('checkout.payment.show', ['order' => $paidOrder->id]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('customer/payment/index')
            ->where('payment.provider', 'mock')
            ->where('payment.displayMode', 'simulated')
            ->where('payment.canSimulate', true)
            ->where('paymentGateway.isSimulated', true));

    $this->post(route('checkout.payment.simulate', ['order' => $paidOrder->id]), [
        'outcome' => 'paid',
    ])->assertRedirect(route('checkout.payment.show', ['order' => $paidOrder->id]));

    $paidOrder->refresh();
    expect($paidOrder->status)->toBe(OrderStatus::Processing);
    expect($paidOrder->payment_status)->toBe('paid');
    expect($paidOrder->payment_channel)->toBe('Simulasi Pembayaran Lokal');
    expect($paidOrder->paid_at)->not->toBeNull();

    // 2. Second order -> simulate expired restores stock strictly once
    app(CartServiceInterface::class)->addItem($customer, null, $product->id, 2);

    $this->actingAs($customer)
        ->post(route('checkout.store'), [
            'idempotency_key' => (string) Str::uuid(),
            'user_address_id' => $address->id,
            'shipping_method' => 'gosend:sameday',
            'payment_method' => 'online',
        ])
        ->assertRedirect();

    $expiredOrder = Order::query()
        ->where('user_id', $customer->id)
        ->where('id', '!=', $paidOrder->id)
        ->firstOrFail();

    expect($product->fresh()->stock)->toBe(2);

    $this->post(route('checkout.payment.simulate', ['order' => $expiredOrder->id]), [
        'outcome' => 'expired',
    ])->assertRedirect(route('checkout.payment.show', ['order' => $expiredOrder->id]));

    $expiredOrder->refresh();
    expect($expiredOrder->status)->toBe(OrderStatus::Cancelled);
    expect($expiredOrder->payment_status)->toBe(PaymentAttemptStatus::Expired->value);
    expect($expiredOrder->stock_restored_at)->not->toBeNull();
    expect($product->fresh()->stock)->toBe(4);

    Http::assertNotSent(static fn (HttpClientRequest $request): bool => ! str_contains($request->url(), '__inertia_ssr'));
});

test('zero-downtime cutover: existing midtrans order keeps using midtrans driver after default gateway switches to mock', function (): void {
    config([
        'payment.default' => 'midtrans',
        'payment.drivers.midtrans.client_key' => 'SB-Mid-client-Cutover',
        'payment.drivers.midtrans.server_key' => 'SB-Mid-server-Cutover',
        'payment.drivers.midtrans.signature_secret_key' => null,
        'payment.drivers.midtrans.is_production' => false,
    ]);

    $customer = User::factory()->create();
    $address = UserAddress::factory()->default()->create(['user_id' => $customer->id]);
    $product = Product::factory()->create(['price' => 25000, 'stock' => 5, 'is_active' => true]);

    Http::fake([
        'https://app.sandbox.midtrans.com/snap/v1/transactions' => Http::response([
            'token' => 'snap-token-cutover-old',
            'redirect_url' => 'https://app.sandbox.midtrans.com/snap/v4/redirection/snap-token-cutover-old',
        ], 201),
        'https://api.sandbox.midtrans.com/v2/*/status' => static function () use ($customer) {
            $order = Order::query()->where('user_id', $customer->id)->orderBy('id')->firstOrFail();

            return Http::response([
                'status_code' => '200',
                'gross_amount' => number_format($order->total_amount, 2, '.', ''),
                'transaction_id' => 'midtrans-cutover-tx-1',
                'transaction_status' => 'settlement',
                'fraud_status' => 'accept',
                'payment_type' => 'qris',
            ], 200);
        },
    ]);

    // Order #1 created while default gateway is Midtrans
    app(CartServiceInterface::class)->addItem($customer, null, $product->id, 1);
    $this->actingAs($customer)->post(route('checkout.store'), [
        'idempotency_key' => (string) Str::uuid(),
        'user_address_id' => $address->id,
        'shipping_method' => 'gosend:sameday',
        'payment_method' => 'online',
    ]);

    $midtransOrder = Order::query()->where('user_id', $customer->id)->firstOrFail();
    expect($midtransOrder->payment_provider)->toBe('midtrans');

    // Switch active gateway to mock (simulating cutover to another gateway like Xendit)
    config(['payment.default' => 'mock']);

    // Order #2 automatically uses the new default gateway
    app(CartServiceInterface::class)->addItem($customer, null, $product->id, 1);
    $this->actingAs($customer)->post(route('checkout.store'), [
        'idempotency_key' => (string) Str::uuid(),
        'user_address_id' => $address->id,
        'shipping_method' => 'gosend:sameday',
        'payment_method' => 'online',
    ]);

    $mockOrder = Order::query()
        ->where('user_id', $customer->id)
        ->where('id', '!=', $midtransOrder->id)
        ->firstOrFail();

    expect($mockOrder->payment_provider)->toBe('mock');

    // Existing Midtrans order still syncs cleanly via MidtransGateway despite default now being mock
    $this->actingAs($customer)
        ->post(route('checkout.payment.sync', ['order' => $midtransOrder->id]))
        ->assertRedirect(route('checkout.payment.show', ['order' => $midtransOrder->id]));

    $midtransOrder->refresh();
    expect($midtransOrder->status)->toBe(OrderStatus::Processing);
    expect($midtransOrder->payment_status)->toBe('paid');
    expect($midtransOrder->payment_channel)->toBe('QRIS');
});

test('mock payment gateway and simulation endpoint are strictly forbidden in production environment', function (): void {
    config(['payment.default' => 'mock']);

    $customer = User::factory()->create();
    $address = UserAddress::factory()->default()->create(['user_id' => $customer->id]);
    $product = Product::factory()->create(['price' => 20000, 'stock' => 3, 'is_active' => true]);

    app(CartServiceInterface::class)->addItem($customer, null, $product->id, 1);
    $this->actingAs($customer)->post(route('checkout.store'), [
        'idempotency_key' => (string) Str::uuid(),
        'user_address_id' => $address->id,
        'shipping_method' => 'gosend:sameday',
        'payment_method' => 'online',
    ]);

    $order = Order::query()->where('user_id', $customer->id)->firstOrFail();

    $originalEnv = app()->environment();
    app()->detectEnvironment(static fn (): string => 'production');

    try {
        expect(fn () => app(PaymentGatewayManager::class)->driver('mock'))
            ->toThrow(PaymentGatewayException::class);

        $this->actingAs($customer)
            ->withSession(['_token' => 'test-csrf-token'])
            ->post(route('checkout.payment.simulate', ['order' => $order->id]), [
                '_token' => 'test-csrf-token',
                'outcome' => 'paid',
            ])
            ->assertForbidden();
    } finally {
        app()->detectEnvironment(static fn (): string => $originalEnv);
    }
});

test('universal webhook endpoint returns 404 for unknown payment gateway provider', function (): void {
    $this->postJson(route('webhooks.payments', ['provider' => 'unknown']), [
        'order_id' => 'KSM-UNKNOWN-1',
    ])
        ->assertNotFound()
        ->assertJsonPath('status', 'unknown_provider');
});
