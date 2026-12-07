<?php

use App\Models\User;
use App\Models\UserAddress;
use Inertia\Testing\AssertableInertia as Assert;

test('customer can create addresses with coordinates, switch default atomically, update, and delete with default fallback', function () {
    $customer = User::factory()->create();
    $this->actingAs($customer);

    $this->post(route('customer.settings.addresses.store'), [
        'label' => 'Rumah',
        'recipient_name' => 'Siti Aminah',
        'phone' => '081288441122',
        'province_name' => 'Jawa Barat',
        'city_name' => 'Kota Bogor',
        'district_name' => 'Tanah Sareal',
        'postal_code' => '16164',
        'full_address' => 'Jl. Cimanggu Permai Blok B2 No. 14',
        'courier_notes' => 'Pagar hijau',
        'latitude' => -6.5653412,
        'longitude' => 106.7918456,
        'is_default' => false,
    ])->assertRedirect(route('customer.settings.index', ['tab' => 'addresses']));

    $firstAddress = $customer->addresses()->firstOrFail();
    expect($firstAddress->is_default)->toBeTrue();
    expect($firstAddress->province_name)->toBe('Jawa Barat');
    expect($firstAddress->latitude)->toBe(-6.5653412);
    expect($firstAddress->longitude)->toBe(106.7918456);

    $this->post(route('customer.settings.addresses.store'), [
        'label' => 'Kantor',
        'recipient_name' => 'Siti Aminah',
        'phone' => '081288441122',
        'province_name' => 'Jawa Barat',
        'city_name' => 'Kota Bogor',
        'district_name' => 'Bogor Tengah',
        'postal_code' => '16143',
        'full_address' => 'Jl. Raya Pajajaran No. 45',
        'latitude' => -6.5978124,
        'longitude' => 106.8063218,
        'is_default' => false,
    ])->assertRedirect(route('customer.settings.index', ['tab' => 'addresses']));

    $secondAddress = $customer->addresses()->where('label', 'Kantor')->firstOrFail();
    expect($secondAddress->is_default)->toBeFalse();

    $this->patch(route('customer.settings.addresses.default', $secondAddress))
        ->assertRedirect(route('customer.settings.index', ['tab' => 'addresses']));

    expect($firstAddress->fresh()->is_default)->toBeFalse();
    expect($secondAddress->fresh()->is_default)->toBeTrue();

    $this->patch(route('customer.settings.addresses.update', $secondAddress), [
        'label' => 'Kantor Utama',
        'recipient_name' => 'Siti Aminah',
        'phone' => '081288441122',
        'province_name' => 'Jawa Barat',
        'city_name' => 'Kota Bogor',
        'district_name' => 'Bogor Tengah',
        'postal_code' => '16143',
        'full_address' => 'Jl. Raya Pajajaran No. 45, Gedung A',
        'latitude' => -6.5980001,
        'longitude' => 106.8070002,
        'is_default' => true,
    ])->assertRedirect(route('customer.settings.index', ['tab' => 'addresses']));

    expect($secondAddress->fresh()->label)->toBe('Kantor Utama');
    expect($secondAddress->fresh()->latitude)->toBe(-6.5980001);

    $this->get(route('checkout'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('customer/checkout/index')
            ->has('addresses', 2)
            ->where('addresses.0.label', 'Kantor Utama')
            ->where('addresses.0.provinceName', 'Jawa Barat')
            ->where('addresses.0.cityName', 'Kota Bogor')
            ->where('addresses.0.districtName', 'Bogor Tengah')
            ->where('addresses.0.latitude', -6.5980001)
            ->where('addresses.0.longitude', 106.8070002)
            ->where('addresses.0.isDefault', true));

    $this->delete(route('customer.settings.addresses.destroy', $secondAddress))
        ->assertRedirect(route('customer.settings.index', ['tab' => 'addresses']));

    expect($customer->addresses()->count())->toBe(1);
    expect($firstAddress->fresh()->is_default)->toBeTrue();
});

test('customer address validates required province, postal code, and coordinate bounds', function () {
    $customer = User::factory()->create();
    $this->actingAs($customer);

    $this->from(route('customer.settings.index', ['tab' => 'addresses']))
        ->post(route('customer.settings.addresses.store'), [
            'label' => 'Rumah',
            'recipient_name' => 'Siti Aminah',
            'phone' => '081288441122',
            'province_name' => '',
            'city_name' => 'Kota Bogor',
            'district_name' => 'Tanah Sareal',
            'postal_code' => 'abc',
            'full_address' => 'Jl. Cimanggu Permai Blok B2 No. 14',
            'latitude' => 95.123456,
            'longitude' => 200.654321,
        ])
        ->assertSessionHasErrors([
            'province_name',
            'postal_code',
            'latitude',
            'longitude',
        ]);

    expect($customer->addresses()->count())->toBe(0);
});

test('customer cannot update, delete, or set default another users address', function () {
    $owner = User::factory()->create();
    $intruder = User::factory()->create();
    $address = UserAddress::factory()->default()->create(['user_id' => $owner->id]);

    $this->actingAs($intruder);

    $this->patch(route('customer.settings.addresses.default', $address))
        ->assertForbidden();

    $this->patch(route('customer.settings.addresses.update', $address), [
        'label' => 'Hacked',
        'recipient_name' => 'Intruder',
        'phone' => '081200000000',
        'province_name' => 'Jawa Barat',
        'city_name' => 'Kota Bogor',
        'district_name' => 'Bogor Barat',
        'postal_code' => '16111',
        'full_address' => 'Jl. Tidak Sah No. 1',
        'latitude' => -6.5971469,
        'longitude' => 106.7918890,
    ])->assertForbidden();

    $this->delete(route('customer.settings.addresses.destroy', $address))
        ->assertForbidden();

    expect($address->fresh()->label)->not->toBe('Hacked');
});
