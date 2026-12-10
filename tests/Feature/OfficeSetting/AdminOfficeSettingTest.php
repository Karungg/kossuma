<?php

use App\Models\Cart\Cart;
use App\Models\Cart\CartItem;
use App\Models\Category\Category;
use App\Models\OfficeSetting\OfficeSetting;
use App\Models\Order\Order;
use App\Models\Product\Product;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

function createOfficeSettingAdmin(): User
{
    $role = Role::firstOrCreate(['name' => 'Admin']);
    $user = User::factory()->create();
    $user->assignRole($role);

    return $user;
}

function createOfficeSettingCustomer(): User
{
    $role = Role::firstOrCreate(['name' => 'Customer']);
    $user = User::factory()->create(['phone' => '081277778888']);
    $user->assignRole($role);

    return $user;
}

test('guests are redirected and customers are forbidden from admin office settings', function () {
    $customer = createOfficeSettingCustomer();

    $this->get(route('admin.office-settings.edit'))->assertRedirect(route('login'));
    $this->put(route('admin.office-settings.update'), [])->assertRedirect(route('login'));

    $this->actingAs($customer);
    $this->get(route('admin.office-settings.edit'))->assertForbidden();
    $this->put(route('admin.office-settings.update'), [
        'name' => 'Gerai Tidak Sah',
        'phone' => '081200001111',
        'province_name' => 'Jawa Barat',
        'city_name' => 'Kota Bogor',
        'district_name' => 'Bogor Tengah',
        'postal_code' => '16114',
        'full_address' => 'Jl. Tidak Sah No. 99',
        'latitude' => -6.5971469,
        'longitude' => 106.7918890,
    ])->assertForbidden();
});

test('admin can view office settings with automatic default initialization', function () {
    $admin = createOfficeSettingAdmin();

    expect(OfficeSetting::query()->count())->toBe(0);

    $this->actingAs($admin)
        ->get(route('admin.office-settings.edit'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/office-settings/index')
            ->where('officeSetting.name', 'Kossuma Kota Bogor (Head Office)')
            ->where('officeSetting.cityName', 'Kota Bogor')
            ->where('officeSetting.districtName', 'Bogor Tengah')
            ->where('officeSetting.postalCode', '16114'));

    expect(OfficeSetting::query()->count())->toBe(1);
});

test('admin can update office settings and changes reflect immediately on checkout pickup and order snapshot', function () {
    $admin = createOfficeSettingAdmin();
    $customer = createOfficeSettingCustomer();

    $this->actingAs($admin)
        ->put(route('admin.office-settings.update'), [
            'name' => 'Gerai Utama Kossuma Pajajaran',
            'phone' => '081299887766',
            'province_name' => 'Jawa Barat',
            'city_name' => 'Kota Bogor',
            'district_name' => 'Bogor Timur',
            'postal_code' => '16143',
            'full_address' => 'Jl. Raya Pajajaran No. 88, Baranangsiang',
            'latitude' => -6.6012345,
            'longitude' => 106.8098765,
            'operating_hours' => 'Senin – Minggu, 07:30 – 18:00 WIB',
        ])
        ->assertRedirect(route('admin.office-settings.edit'));

    $office = OfficeSetting::query()->firstOrFail();
    expect($office->name)->toBe('Gerai Utama Kossuma Pajajaran');
    expect($office->district_name)->toBe('Bogor Timur');
    expect($office->postal_code)->toBe('16143');
    expect($office->latitude)->toBe(-6.6012345);
    expect($office->longitude)->toBe(106.8098765);

    $category = Category::factory()->create();
    $product = Product::factory()->create([
        'category_id' => $category->id,
        'price' => 35000,
        'stock' => 10,
        'is_active' => true,
    ]);

    $cart = Cart::query()->create(['user_id' => $customer->id]);
    CartItem::query()->create([
        'cart_id' => $cart->id,
        'product_id' => $product->id,
        'quantity' => 1,
        'unit_price_snapshot' => 35000,
        'is_selected' => true,
    ]);

    $this->actingAs($customer)
        ->get(route('checkout'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('customer/checkout/index')
            ->where('shippingOptions.0.id', 'pickup:store')
            ->where('shippingOptions.0.description', 'Jl. Raya Pajajaran No. 88, Baranangsiang, Bogor Timur, Kota Bogor'));

    $this->actingAs($customer)
        ->post(route('checkout.store'), [
            'idempotency_key' => (string) Str::uuid(),
            'user_address_id' => null,
            'shipping_method' => 'pickup:store',
            'payment_method' => 'cod',
            'customer_note' => 'Saya ambil jam 2 siang',
        ])
        ->assertRedirect();

    $order = Order::query()->where('user_id', $customer->id)->latest('id')->firstOrFail();
    expect($order->shipping_address_snapshot['label'])->toBe('Gerai Utama Kossuma Pajajaran');
    expect($order->shipping_address_snapshot['fullAddress'])->toBe('Jl. Raya Pajajaran No. 88, Baranangsiang');
    expect($order->shipping_address_snapshot['district'])->toBe('Bogor Timur');
    expect($order->shipping_address_snapshot['city'])->toBe('Kota Bogor');
    expect($order->shipping_address_snapshot['provinceName'])->toBe('Jawa Barat');
    expect($order->shipping_address_snapshot['postalCode'])->toBe('16143');
    expect((float) $order->shipping_address_snapshot['latitude'])->toBe(-6.6012345);
    expect((float) $order->shipping_address_snapshot['longitude'])->toBe(106.8098765);
});

test('admin office settings validates phone, postal code, and coordinates', function () {
    $admin = createOfficeSettingAdmin();

    $this->actingAs($admin)
        ->from(route('admin.office-settings.edit'))
        ->put(route('admin.office-settings.update'), [
            'name' => '',
            'phone' => 'invalid-phone',
            'province_name' => 'Jawa Barat',
            'city_name' => 'Kota Bogor',
            'district_name' => 'Bogor Tengah',
            'postal_code' => '123',
            'full_address' => 'Jl. Merdeka No. 22',
            'latitude' => -120.5,
            'longitude' => 250.2,
        ])
        ->assertSessionHasErrors([
            'name',
            'phone',
            'postal_code',
            'latitude',
            'longitude',
        ]);
});
