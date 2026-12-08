<?php

use App\Contracts\Cart\CartServiceInterface;
use App\Contracts\Order\AdminOrderServiceInterface;
use App\Enums\Promotion\DiscountType;
use App\Enums\Promotion\VoucherTargetType;
use App\Models\Order\Order;
use App\Models\Product\Product;
use App\Models\Promotion\Voucher;
use App\Models\Promotion\VoucherUsage;
use App\Models\Role;
use App\Models\User;
use App\Models\UserAddress;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

function createVoucherAdmin(): User
{
    $role = Role::firstOrCreate(['name' => 'Admin']);
    $user = User::factory()->create();
    $user->assignRole($role);

    return $user;
}

function createVoucherCustomer(): User
{
    $role = Role::firstOrCreate(['name' => 'Customer']);
    $user = User::factory()->create(['phone' => '081277009988']);
    $user->assignRole($role);

    return $user;
}

test('guests are redirected and customers are forbidden from admin voucher routes', function () {
    $customer = createVoucherCustomer();
    $voucher = Voucher::factory()->create();

    $this->get(route('admin.vouchers.index'))->assertRedirect(route('login'));
    $this->post(route('admin.vouchers.store'), [])->assertRedirect(route('login'));

    $this->actingAs($customer);
    $this->get(route('admin.vouchers.index'))->assertForbidden();
    $this->get(route('admin.vouchers.create'))->assertForbidden();
    $this->post(route('admin.vouchers.store'), [])->assertForbidden();
    $this->get(route('admin.vouchers.edit', $voucher))->assertForbidden();
    $this->put(route('admin.vouchers.update', $voucher), [])->assertForbidden();
    $this->patch(route('admin.vouchers.toggle', $voucher))->assertForbidden();
    $this->delete(route('admin.vouchers.destroy', $voucher))->assertForbidden();
});

test('admin can create, update, toggle, and delete vouchers', function () {
    $admin = createVoucherAdmin();

    $this->actingAs($admin);

    $this->post(route('admin.vouchers.store'), [
        'code' => 'kossuma20',
        'name' => 'Diskon 20% Anggota',
        'description' => 'Maksimal potongan Rp25.000',
        'target_type' => VoucherTargetType::ProductPrice->value,
        'discount_type' => DiscountType::Percentage->value,
        'discount_value' => 20,
        'min_purchase_amount' => 50000,
        'max_discount_amount' => 25000,
        'usage_limit' => 50,
        'per_user_limit' => 2,
        'starts_at' => now()->subHour()->format('Y-m-d H:i:s'),
        'expires_at' => now()->addMonth()->format('Y-m-d H:i:s'),
        'is_active' => true,
    ])->assertRedirect(route('admin.vouchers.index'));

    $voucher = Voucher::query()->where('code', 'KOSSUMA20')->firstOrFail();
    expect($voucher->discount_value)->toBe(20);
    expect($voucher->max_discount_amount)->toBe(25000);

    $this->get(route('admin.vouchers.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/promotions/vouchers/index')
            ->has('vouchers.data', 1));

    $this->patch(route('admin.vouchers.toggle', $voucher))->assertRedirect();
    expect($voucher->fresh()->is_active)->toBeFalse();

    $this->put(route('admin.vouchers.update', $voucher), [
        'code' => 'KOSSUMA25',
        'name' => 'Diskon 25% Anggota',
        'target_type' => VoucherTargetType::ProductPrice->value,
        'discount_type' => DiscountType::Percentage->value,
        'discount_value' => 25,
        'min_purchase_amount' => 50000,
        'max_discount_amount' => 30000,
        'usage_limit' => 60,
        'per_user_limit' => 2,
        'starts_at' => now()->subHour()->format('Y-m-d H:i:s'),
        'expires_at' => now()->addMonth()->format('Y-m-d H:i:s'),
        'is_active' => true,
    ])->assertRedirect(route('admin.vouchers.index'));

    expect($voucher->fresh()->code)->toBe('KOSSUMA25');

    $this->delete(route('admin.vouchers.destroy', $voucher))
        ->assertRedirect(route('admin.vouchers.index'));

    expect(Voucher::query()->whereKey($voucher->id)->exists())->toBeFalse();
});

test('customer can validate manual voucher code, redeem at checkout with quota enforcement, and restore quota when cancelled', function () {
    $admin = createVoucherAdmin();
    $customer = createVoucherCustomer();
    $address = UserAddress::factory()->default()->create(['user_id' => $customer->id]);
    $product = Product::factory()->create([
        'price' => 100000,
        'original_price' => null,
        'stock' => 10,
        'is_active' => true,
    ]);

    $voucher = Voucher::factory()->percentage(20, 15000)->create([
        'code' => 'HEMAT20',
        'min_purchase_amount' => 50000,
        'usage_limit' => 1,
        'used_count' => 0,
        'per_user_limit' => 1,
    ]);

    $expiredVoucher = Voucher::factory()->expired()->create(['code' => 'EXPIRED99']);

    app(CartServiceInterface::class)->addItem($customer, null, $product->id, 1);

    $this->actingAs($customer);

    $this->postJson(route('checkout.vouchers.validate'), [
        'voucher_code' => 'EXPIRED99',
        'shipping_method' => 'gosend:sameday',
        'user_address_id' => $address->id,
    ])->assertUnprocessable()->assertJsonValidationErrors(['voucher_code']);

    $this->postJson(route('checkout.vouchers.validate'), [
        'voucher_code' => 'hemat20',
        'shipping_method' => 'gosend:sameday',
        'user_address_id' => $address->id,
    ])
        ->assertOk()
        ->assertJsonPath('voucher.code', 'HEMAT20')
        ->assertJsonPath('discountAmount', 15000);

    $this->post(route('checkout.store'), [
        'idempotency_key' => (string) Str::uuid(),
        'user_address_id' => $address->id,
        'shipping_method' => 'gosend:sameday',
        'voucher_code' => 'HEMAT20',
        'payment_method' => 'cod',
    ])->assertRedirect();

    $order = Order::query()->where('user_id', $customer->id)->latest('id')->firstOrFail();
    expect($order->voucher_id)->toBe($voucher->id);
    expect($order->voucher_code)->toBe('HEMAT20');
    expect($order->discount_amount)->toBe(15000);
    expect($order->total_amount)->toBe(100000 + $order->shipping_fee - 15000 + 1000);
    expect($voucher->fresh()->used_count)->toBe(1);
    expect(VoucherUsage::query()->where('order_id', $order->id)->whereNull('restored_at')->exists())->toBeTrue();

    app(CartServiceInterface::class)->addItem($customer, null, $product->id, 1);

    $this->postJson(route('checkout.vouchers.validate'), [
        'voucher_code' => 'HEMAT20',
        'shipping_method' => 'gosend:sameday',
        'user_address_id' => $address->id,
    ])->assertUnprocessable()->assertJsonValidationErrors(['voucher_code']);

    app(AdminOrderServiceInterface::class)->cancelOrder($admin, $order, 'Permintaan pembatalan pelanggan');

    expect($voucher->fresh()->used_count)->toBe(0);
    expect(VoucherUsage::query()->where('order_id', $order->id)->whereNotNull('restored_at')->exists())->toBeTrue();

    $this->postJson(route('checkout.vouchers.validate'), [
        'voucher_code' => 'HEMAT20',
        'shipping_method' => 'gosend:sameday',
        'user_address_id' => $address->id,
    ])
        ->assertOk()
        ->assertJsonPath('discountAmount', 15000);
});
