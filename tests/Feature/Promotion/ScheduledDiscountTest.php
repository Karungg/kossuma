<?php

use App\Contracts\Cart\CartServiceInterface;
use App\Contracts\Payment\CheckoutServiceInterface;
use App\Enums\Promotion\DiscountType;
use App\Models\Order\Order;
use App\Models\Product\Product;
use App\Models\Promotion\ScheduledDiscount;
use App\Models\Role;
use App\Models\User;
use App\Models\UserAddress;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

function createScheduledDiscountAdmin(): User
{
    $role = Role::firstOrCreate(['name' => 'Admin']);
    $user = User::factory()->create();
    $user->assignRole($role);

    return $user;
}

function createScheduledDiscountCustomer(): User
{
    $role = Role::firstOrCreate(['name' => 'Customer']);
    $user = User::factory()->create(['phone' => '081288001122']);
    $user->assignRole($role);

    return $user;
}

test('guests are redirected and customers are forbidden from admin scheduled discount routes', function () {
    $customer = createScheduledDiscountCustomer();
    $discount = ScheduledDiscount::factory()->create();

    $this->get(route('admin.scheduled-discounts.index'))->assertRedirect(route('login'));
    $this->post(route('admin.scheduled-discounts.store'), [])->assertRedirect(route('login'));

    $this->actingAs($customer);
    $this->get(route('admin.scheduled-discounts.index'))->assertForbidden();
    $this->get(route('admin.scheduled-discounts.create'))->assertForbidden();
    $this->post(route('admin.scheduled-discounts.store'), [])->assertForbidden();
    $this->get(route('admin.scheduled-discounts.edit', $discount))->assertForbidden();
    $this->put(route('admin.scheduled-discounts.update', $discount), [])->assertForbidden();
    $this->patch(route('admin.scheduled-discounts.toggle', $discount))->assertForbidden();
    $this->delete(route('admin.scheduled-discounts.destroy', $discount))->assertForbidden();
});

test('admin can create, update, toggle, and delete scheduled discounts', function () {
    $admin = createScheduledDiscountAdmin();
    $product = Product::factory()->create(['price' => 40000, 'original_price' => null]);

    $this->actingAs($admin);

    $this->post(route('admin.scheduled-discounts.store'), [
        'name' => 'Promo Jumat Berkah',
        'discount_type' => DiscountType::Percentage->value,
        'discount_value' => 20,
        'max_discount_amount' => 10000,
        'applicable_days' => ['Friday'],
        'specific_dates' => ['2026-12-25'],
        'start_time' => '08:00',
        'end_time' => '20:00',
        'starts_at' => now()->subDay()->format('Y-m-d H:i:s'),
        'ends_at' => now()->addMonth()->format('Y-m-d H:i:s'),
        'is_active' => true,
        'products' => [
            ['product_id' => $product->id, 'quota_limit' => 25],
        ],
    ])->assertRedirect(route('admin.scheduled-discounts.index'));

    $discount = ScheduledDiscount::query()->where('name', 'Promo Jumat Berkah')->firstOrFail();
    expect($discount->products()->count())->toBe(1);
    expect((int) $discount->products()->first()->pivot->quota_limit)->toBe(25);

    $this->get(route('admin.scheduled-discounts.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/promotions/scheduled-discounts/index')
            ->has('discounts.data', 1));

    $this->patch(route('admin.scheduled-discounts.toggle', $discount))->assertRedirect();
    expect($discount->fresh()->is_active)->toBeFalse();

    $this->put(route('admin.scheduled-discounts.update', $discount), [
        'name' => 'Promo Jumat Berkah Spesial',
        'discount_type' => DiscountType::FixedAmount->value,
        'discount_value' => 8000,
        'applicable_days' => ['Friday', 'Saturday'],
        'start_time' => '07:00',
        'end_time' => '21:00',
        'starts_at' => now()->subDay()->format('Y-m-d H:i:s'),
        'ends_at' => now()->addMonth()->format('Y-m-d H:i:s'),
        'is_active' => true,
        'products' => [
            ['product_id' => $product->id, 'quota_limit' => 30],
        ],
    ])->assertRedirect(route('admin.scheduled-discounts.index'));

    expect($discount->fresh()->name)->toBe('Promo Jumat Berkah Spesial');

    $this->delete(route('admin.scheduled-discounts.destroy', $discount))
        ->assertRedirect(route('admin.scheduled-discounts.index'));

    expect(ScheduledDiscount::query()->whereKey($discount->id)->exists())->toBeFalse();
});

test('scheduled discount applies deterministically by day and time across catalog, cart, checkout, and restores quota on cancel', function () {
    Carbon::setTestNow(Carbon::create(2026, 12, 11, 10, 0, 0, 'Asia/Jakarta'));

    $customer = createScheduledDiscountCustomer();
    $address = UserAddress::factory()->default()->create(['user_id' => $customer->id]);
    $product = Product::factory()->create([
        'name' => 'Pempek Kapal Selam',
        'slug' => 'pempek-kapal-selam',
        'price' => 45000,
        'original_price' => 50000,
        'stock' => 10,
        'is_preorder' => true,
        'preorder_days' => 2,
        'is_active' => true,
    ]);

    $campaign = ScheduledDiscount::factory()->create([
        'name' => 'Promo Jumat Hemat',
        'discount_type' => DiscountType::Percentage,
        'discount_value' => 20,
        'max_discount_amount' => 15000,
        'applicable_days' => ['Friday'],
        'start_time' => '08:00:00',
        'end_time' => '18:00:00',
        'starts_at' => now()->subDay(),
        'ends_at' => now()->addWeek(),
        'is_active' => true,
    ]);

    $campaign->products()->attach($product->id, [
        'quota_limit' => 5,
        'sold_count' => 0,
    ]);

    $this->get(route('home', ['on_discount' => 1]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('catalog.total', 1)
            ->where('catalog.data.0.price', 40000)
            ->where('catalog.data.0.originalPrice', 50000)
            ->where('catalog.data.0.promoLabel', 'Promo Jumat Hemat'));

    $this->get(route('products.show', ['slug' => 'pempek-kapal-selam']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('product.price', 40000)
            ->where('product.originalPrice', 50000)
            ->where('product.promoLabel', 'Promo Jumat Hemat'));

    app(CartServiceInterface::class)->addItem($customer, null, $product->id, 2);

    $this->actingAs($customer)
        ->post(route('checkout.store'), [
            'idempotency_key' => (string) Str::uuid(),
            'user_address_id' => $address->id,
            'shipping_method' => 'pickup:store',
            'payment_method' => 'cod',
        ])
        ->assertRedirect();

    $order = Order::query()->where('user_id', $customer->id)->latest('id')->firstOrFail();
    expect($order->subtotal)->toBe(80000);
    expect($order->has_preorder)->toBeTrue();
    expect($order->estimated_dispatch_date?->toDateString())->toBe('2026-12-13');
    expect($order->items()->first()->scheduled_discount_id)->toBe($campaign->id);

    $soldAfterOrder = (int) DB::table('scheduled_discount_product')
        ->where('scheduled_discount_id', $campaign->id)
        ->where('product_id', $product->id)
        ->value('sold_count');
    expect($soldAfterOrder)->toBe(2);

    app(CheckoutServiceInterface::class)->restoreOrderStockOnce($order);

    $soldAfterRestore = (int) DB::table('scheduled_discount_product')
        ->where('scheduled_discount_id', $campaign->id)
        ->where('product_id', $product->id)
        ->value('sold_count');
    expect($soldAfterRestore)->toBe(0);

    Carbon::setTestNow(Carbon::create(2026, 12, 12, 10, 0, 0, 'Asia/Jakarta'));

    $this->get(route('products.show', ['slug' => 'pempek-kapal-selam']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('product.price', 45000)
            ->where('product.promoLabel', null));

    Carbon::setTestNow();
});
