<?php

use App\Enums\Order\OrderStatus;
use App\Enums\ReturnOrder\ReturnReasonCategory;
use App\Enums\ReturnOrder\ReturnResolutionType;
use App\Enums\ReturnOrder\ReturnStatus;
use App\Models\Order\Order;
use App\Models\Order\OrderItem;
use App\Models\Product\Product;
use App\Models\ReturnOrder\ReturnRequest;
use App\Models\Role;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

function createReturnAdmin(): User
{
    $role = Role::query()->firstOrCreate(['name' => 'Admin']);
    $user = User::factory()->create();
    $user->assignRole($role);

    return $user;
}

function createReturnCustomer(): User
{
    $role = Role::query()->firstOrCreate(['name' => 'Customer']);
    $user = User::factory()->create();
    $user->assignRole($role);

    return $user;
}

test('customer can submit refund return with evidence, ship back item, and admin resolves and closes return with notifications', function (): void {
    Storage::fake('public');

    $admin = createReturnAdmin();
    $customer = createReturnCustomer();
    $product = Product::factory()->create(['price' => 40000, 'stock' => 10]);

    $order = Order::factory()->for($customer)->create([
        'status' => OrderStatus::Completed,
        'payment_method' => 'online',
        'payment_status' => 'paid',
        'subtotal' => 80000,
        'shipping_fee' => 12000,
        'service_fee' => 1000,
        'total_amount' => 93000,
        'completed_at' => now()->subDay(),
    ]);

    $orderItem = OrderItem::factory()->for($order)->for($product)->create([
        'product_name' => $product->name,
        'price' => 40000,
        'quantity' => 2,
        'subtotal' => 80000,
    ]);

    $evidencePhoto = UploadedFile::fake()->image('kemasan-rusak.jpg', 600, 600);

    $this->actingAs($customer)
        ->post(route('customer.orders.returns.store', $order), [
            'reason_category' => ReturnReasonCategory::Damaged->value,
            'resolution_type' => ReturnResolutionType::Refund->value,
            'customer_description' => 'Kemasan pempek bocor dan kuah tumpah di dalam kotak saat diterima.',
            'items' => [
                ['order_item_id' => $orderItem->id, 'quantity' => 1],
            ],
            'evidence_files' => [$evidencePhoto],
        ])
        ->assertRedirect(route('customer.returns.index'));

    $returnRequest = ReturnRequest::query()->where('order_id', $order->id)->firstOrFail();

    expect($returnRequest->status)->toBe(ReturnStatus::Requested)
        ->and($returnRequest->refund_amount)->toBe(40000)
        ->and($returnRequest->items()->count())->toBe(1)
        ->and($returnRequest->evidence_files)->toHaveCount(1)
        ->and($admin->unreadNotifications()->count())->toBe(1);

    $storedRelative = ltrim(str_replace('/storage/', '', $returnRequest->evidence_files[0]['path']), '/');
    Storage::disk('public')->assertExists($storedRelative);

    $this->actingAs($customer)
        ->get(route('customer.returns.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('customer/returns/index')
            ->has('returns', 1)
            ->where('returns.0.returnNumber', $returnRequest->return_number)
            ->where('returns.0.status', ReturnStatus::Requested->value));

    $this->actingAs($admin)
        ->get(route('admin.returns.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/returns/index')
            ->where('stats.requested', 1)
            ->has('returns.data', 1));

    $this->actingAs($admin)
        ->post(route('admin.returns.approve', $returnRequest), [
            'requires_return_shipment' => true,
            'refund_amount' => 40000,
            'admin_decision_notes' => 'Disetujui, mohon kirim balik kemasan yang rusak ke Head Office.',
        ])
        ->assertRedirect();

    $returnRequest->refresh();
    expect($returnRequest->status)->toBe(ReturnStatus::Approved)
        ->and($returnRequest->requires_return_shipment)->toBeTrue()
        ->and($customer->unreadNotifications()->count())->toBe(1);

    $this->actingAs($customer)
        ->post(route('customer.returns.ship-back', $returnRequest), [
            'return_courier_name' => 'Paxel',
            'return_tracking_number' => 'PXL-RET-998877',
        ])
        ->assertRedirect();

    $returnRequest->refresh();
    expect($returnRequest->status)->toBe(ReturnStatus::ShippedBack)
        ->and($returnRequest->return_courier_name)->toBe('Paxel')
        ->and($returnRequest->return_tracking_number)->toBe('PXL-RET-998877');

    $this->actingAs($admin)
        ->post(route('admin.returns.resolve', $returnRequest), [
            'refund_amount' => 40000,
            'admin_decision_notes' => 'Transfer pengembalian dana selesai diproses.',
        ])
        ->assertRedirect();

    $returnRequest->refresh();
    $order->refresh();

    expect($returnRequest->status)->toBe(ReturnStatus::Refunded)
        ->and($returnRequest->resolved_at)->not->toBeNull()
        ->and($order->payment_status)->toBe('refunded');

    $this->actingAs($admin)
        ->post(route('admin.returns.close', $returnRequest))
        ->assertRedirect();

    expect($returnRequest->fresh()->status)->toBe(ReturnStatus::Closed);
});

test('admin can approve exchange without return shipment and resolve with replacement tracking number', function (): void {
    Storage::fake('public');

    $admin = createReturnAdmin();
    $customer = createReturnCustomer();
    $product = Product::factory()->create(['price' => 35000]);

    $order = Order::factory()->for($customer)->create([
        'status' => OrderStatus::Shipped,
        'payment_status' => 'paid',
        'subtotal' => 35000,
        'total_amount' => 48000,
    ]);
    $orderItem = OrderItem::factory()->for($order)->for($product)->create([
        'price' => 35000,
        'quantity' => 1,
        'subtotal' => 35000,
    ]);

    $this->actingAs($customer)
        ->post(route('customer.orders.returns.store', $order), [
            'reason_category' => ReturnReasonCategory::ExpiredOrSpoiled->value,
            'resolution_type' => ReturnResolutionType::Exchange->value,
            'customer_description' => 'Produk frozen sudah mencair dan berbau asam saat diterima.',
            'items' => [
                ['order_item_id' => $orderItem->id, 'quantity' => 1],
            ],
            'evidence_files' => [UploadedFile::fake()->image('bukti-basi.png', 400, 400)],
        ])
        ->assertRedirect(route('customer.returns.index'));

    $returnRequest = ReturnRequest::query()->where('order_id', $order->id)->firstOrFail();

    $this->actingAs($admin)
        ->post(route('admin.returns.approve', $returnRequest), [
            'requires_return_shipment' => false,
            'admin_decision_notes' => 'Makanan rusak tidak perlu dikirim balik, kami kirim produk baru.',
        ])
        ->assertRedirect();

    $this->actingAs($admin)
        ->post(route('admin.returns.resolve', $returnRequest), [
            'exchange_courier_name' => 'GoSend Instan',
            'exchange_tracking_number' => 'GSD-EXCH-12345',
        ])
        ->assertRedirect();

    $returnRequest->refresh();
    expect($returnRequest->status)->toBe(ReturnStatus::Exchanged)
        ->and($returnRequest->exchange_courier_name)->toBe('GoSend Instan')
        ->and($returnRequest->exchange_tracking_number)->toBe('GSD-EXCH-12345');
});

test('return request enforces warranty window, duplicate active guard, quantity bounds, rejection notes, and anti-idor authorization', function (): void {
    Storage::fake('public');

    $admin = createReturnAdmin();
    $customer = createReturnCustomer();
    $intruder = createReturnCustomer();
    $product = Product::factory()->create(['price' => 25000]);

    $expiredOrder = Order::factory()->for($customer)->create([
        'status' => OrderStatus::Completed,
        'completed_at' => now()->subDays(10),
    ]);
    $expiredItem = OrderItem::factory()->for($expiredOrder)->for($product)->create([
        'price' => 25000,
        'quantity' => 1,
    ]);

    $this->actingAs($customer)
        ->from(route('customer.orders.index'))
        ->post(route('customer.orders.returns.store', $expiredOrder), [
            'reason_category' => ReturnReasonCategory::Damaged->value,
            'resolution_type' => ReturnResolutionType::Refund->value,
            'customer_description' => 'Mengajukan retur melewati batas masa garansi 7 hari.',
            'items' => [['order_item_id' => $expiredItem->id, 'quantity' => 1]],
            'evidence_files' => [UploadedFile::fake()->image('expired.jpg')],
        ])
        ->assertSessionHasErrors('order');

    $validOrder = Order::factory()->for($customer)->create([
        'status' => OrderStatus::Completed,
        'completed_at' => now()->subDays(2),
    ]);
    $validItem = OrderItem::factory()->for($validOrder)->for($product)->create([
        'price' => 25000,
        'quantity' => 1,
    ]);

    $this->actingAs($intruder)
        ->post(route('customer.orders.returns.store', $validOrder), [
            'reason_category' => ReturnReasonCategory::Damaged->value,
            'resolution_type' => ReturnResolutionType::Refund->value,
            'customer_description' => 'Mencoba mengajukan retur untuk pesanan pengguna lain.',
            'items' => [['order_item_id' => $validItem->id, 'quantity' => 1]],
            'evidence_files' => [UploadedFile::fake()->image('idor.jpg')],
        ])
        ->assertForbidden();

    $this->actingAs($customer)
        ->from(route('customer.orders.index'))
        ->post(route('customer.orders.returns.store', $validOrder), [
            'reason_category' => ReturnReasonCategory::Incomplete->value,
            'resolution_type' => ReturnResolutionType::Refund->value,
            'customer_description' => 'Jumlah barang yang diajukan melebihi pesanan.',
            'items' => [['order_item_id' => $validItem->id, 'quantity' => 5]],
            'evidence_files' => [UploadedFile::fake()->image('qty.jpg')],
        ])
        ->assertSessionHasErrors('items');

    $this->actingAs($customer)
        ->post(route('customer.orders.returns.store', $validOrder), [
            'reason_category' => ReturnReasonCategory::WrongItem->value,
            'resolution_type' => ReturnResolutionType::Refund->value,
            'customer_description' => 'Varian barang yang datang berbeda dengan yang dipesan.',
            'items' => [['order_item_id' => $validItem->id, 'quantity' => 1]],
            'evidence_files' => [UploadedFile::fake()->image('wrong.jpg')],
        ])
        ->assertRedirect(route('customer.returns.index'));

    $createdReturn = ReturnRequest::query()->where('order_id', $validOrder->id)->firstOrFail();

    $this->actingAs($customer)
        ->from(route('customer.orders.index'))
        ->post(route('customer.orders.returns.store', $validOrder), [
            'reason_category' => ReturnReasonCategory::WrongItem->value,
            'resolution_type' => ReturnResolutionType::Refund->value,
            'customer_description' => 'Mengajukan retur kedua saat retur pertama masih aktif.',
            'items' => [['order_item_id' => $validItem->id, 'quantity' => 1]],
            'evidence_files' => [UploadedFile::fake()->image('dup.jpg')],
        ])
        ->assertSessionHasErrors('order');

    $this->get(route('admin.returns.index'))->assertForbidden();
    $this->actingAs($intruder)->get(route('admin.returns.show', $createdReturn))->assertForbidden();

    $this->actingAs($admin)
        ->from(route('admin.returns.show', $createdReturn))
        ->post(route('admin.returns.reject', $createdReturn), [
            'admin_decision_notes' => 'singkat',
        ])
        ->assertSessionHasErrors('admin_decision_notes');

    $this->actingAs($admin)
        ->post(route('admin.returns.reject', $createdReturn), [
            'admin_decision_notes' => 'Bukti foto tidak menunjukkan ketidaksesuaian dengan varian yang dipesan.',
        ])
        ->assertRedirect();

    expect($createdReturn->fresh()->status)->toBe(ReturnStatus::Rejected);
});
