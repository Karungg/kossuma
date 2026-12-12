<?php

use App\Enums\Order\OrderStatus;
use App\Models\Chat\ChatQuickReply;
use App\Models\Chat\Conversation;
use App\Models\Chat\Message;
use App\Models\Order\Order;
use App\Models\Order\OrderItem;
use App\Models\Product\Product;
use App\Models\Promotion\ScheduledDiscount;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\ChatQuickReplySeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

function createChatAdmin(string $name = 'Admin Siti'): User
{
    $role = Role::firstOrCreate(['name' => 'Admin']);
    $user = User::factory()->create(['name' => $name]);
    $user->assignRole($role);

    return $user;
}

function createChatCustomer(string $name = 'Pelanggan Dewi'): User
{
    $role = Role::firstOrCreate(['name' => 'Customer']);
    $user = User::factory()->create(['name' => $name]);
    $user->assignRole($role);

    return $user;
}

test('guests must login before accessing customer chat or sending messages', function () {
    $this->get(route('customer.chat.index'))->assertRedirect(route('login'));
    $this->get(route('customer.chat.widget'))->assertRedirect(route('login'));
    $this->post(route('customer.chat.messages.store'), ['body' => 'Halo'])->assertRedirect(route('login'));
    $this->get(route('admin.chat.index'))->assertRedirect(route('login'));
});

test('customers cannot access admin chat routes or quick reply management', function () {
    $customer = createChatCustomer();
    $conversation = Conversation::factory()->create(['customer_id' => $customer->id]);
    $quickReply = ChatQuickReply::factory()->create();

    $this->actingAs($customer);

    $this->get(route('admin.chat.index'))->assertForbidden();
    $this->post(route('admin.chat.messages.store', $conversation), ['body' => 'Coba'])->assertForbidden();
    $this->post(route('admin.chat.quick-replies.store'), [
        'audience' => 'customer',
        'label' => 'Test',
        'body' => 'Isi test',
    ])->assertForbidden();
    $this->put(route('admin.chat.quick-replies.update', $quickReply), [
        'audience' => 'customer',
        'label' => 'Ubah',
        'body' => 'Isi ubah',
    ])->assertForbidden();
    $this->delete(route('admin.chat.quick-replies.destroy', $quickReply))->assertForbidden();
});

test('customer can send message with paid processing order context, photo attachment, and view widget payload', function () {
    Storage::fake('public');
    $this->seed(ChatQuickReplySeeder::class);

    $customer = createChatCustomer();
    $otherCustomer = createChatCustomer('Pelanggan Lain');
    $product = Product::factory()->create(['name' => 'Risol Mayo Spesial']);

    $paidProcessingOrder = Order::factory()->create([
        'user_id' => $customer->id,
        'order_number' => 'KSM-20261130-1001',
        'status' => OrderStatus::Processing,
        'payment_status' => 'paid',
        'total_amount' => 75000,
    ]);
    OrderItem::factory()->create([
        'order_id' => $paidProcessingOrder->id,
        'product_id' => $product->id,
        'product_name' => $product->name,
        'product_slug' => $product->slug,
    ]);

    $unpaidOrder = Order::factory()->pendingPayment()->create([
        'user_id' => $customer->id,
        'order_number' => 'KSM-20261130-1002',
    ]);

    $otherCustomerOrder = Order::factory()->create([
        'user_id' => $otherCustomer->id,
        'status' => OrderStatus::Processing,
        'payment_status' => 'paid',
    ]);

    $this->actingAs($customer);

    // Opening /chat with valid paid+processing order pre-selects context & shows only paid+processing orders
    $this->get(route('customer.chat.index', ['order' => $paidProcessingOrder->id]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('customer/chat/index')
            ->has('pendingShipmentOrders', 1)
            ->where('pendingShipmentOrders.0.orderNumber', 'KSM-20261130-1001')
            ->where('selectedOrderContext.id', $paidProcessingOrder->id)
            ->has('quickReplies', 4));

    // Rejects attaching unpaid order or another user's order
    $this->from(route('customer.chat.index'))
        ->post(route('customer.chat.messages.store'), [
            'body' => 'Cek pesanan belum bayar',
            'attached_order_id' => $unpaidOrder->id,
        ])
        ->assertSessionHasErrors('attached_order_id');

    $this->from(route('customer.chat.index'))
        ->post(route('customer.chat.messages.store'), [
            'body' => 'Cek pesanan orang lain',
            'attached_order_id' => $otherCustomerOrder->id,
        ])
        ->assertSessionHasErrors('attached_order_id');

    // Sends valid message with photo + paid processing order context via JSON (Floating Widget)
    $photo = UploadedFile::fake()->image('bukti-tanya.jpg', 500, 500);

    $this->postJson(route('customer.chat.messages.store'), [
        'body' => 'Admin, pesanan saya kapan dikirim ya?',
        'attached_order_id' => $paidProcessingOrder->id,
        'attachment' => $photo,
    ])
        ->assertCreated()
        ->assertJsonPath('messages.0.body', 'Admin, pesanan saya kapan dikirim ya?')
        ->assertJsonPath('messages.0.attachedOrder.orderNumber', 'KSM-20261130-1001');

    $message = Message::query()->firstOrFail();
    expect($message->sender_role)->toBe('customer')
        ->and($message->attached_order_id)->toBe($paidProcessingOrder->id)
        ->and($message->attachment_path)->not->toBeNull();
    Storage::disk('public')->assertExists((string) $message->attachment_path);

    $conversation = Conversation::query()->where('customer_id', $customer->id)->firstOrFail();
    expect($conversation->admin_unread_count)->toBe(1);

    // Floating widget endpoint returns payload cleanly
    $this->getJson(route('customer.chat.widget'))
        ->assertOk()
        ->assertJsonCount(1, 'messages')
        ->assertJsonCount(1, 'pendingShipmentOrders')
        ->assertJsonCount(4, 'quickReplies');
});

test('multiple admins can reply with visible or hidden names while internal admin view retains real names', function () {
    Storage::fake('public');

    $customer = createChatCustomer('Ibu Lestari');
    $adminA = createChatAdmin('Admin Aisyah');
    $adminB = createChatAdmin('Admin Fatimah');

    $this->actingAs($customer)
        ->post(route('customer.chat.messages.store'), [
            'body' => 'Halo admin, mau tanya stok risol.',
        ])
        ->assertRedirect(route('customer.chat.index'));

    $conversation = Conversation::query()->where('customer_id', $customer->id)->firstOrFail();

    // Admin A opens inbox -> resets admin unread count
    $this->actingAs($adminA)
        ->get(route('admin.chat.index', ['conversation' => $conversation->id]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/chat/index')
            ->where('activeConversation.id', $conversation->id)
            ->has('messages', 1));

    expect($conversation->fresh()->admin_unread_count)->toBe(0);

    // Admin A replies with visible name
    $this->actingAs($adminA)
        ->post(route('admin.chat.messages.store', $conversation), [
            'body' => 'Halo Kak, stok risol mayo tersedia hari ini.',
            'hide_sender_name' => false,
        ])
        ->assertRedirect(route('admin.chat.index', ['conversation' => $conversation->id]));

    // Admin B replies with hidden name + photo
    $adminPhoto = UploadedFile::fake()->image('stok-risol.png', 400, 400);

    $this->actingAs($adminB)
        ->post(route('admin.chat.messages.store', $conversation), [
            'body' => 'Ini foto kemasan terbarunya ya Kak.',
            'hide_sender_name' => true,
            'attachment' => $adminPhoto,
        ])
        ->assertRedirect(route('admin.chat.index', ['conversation' => $conversation->id]));

    expect($conversation->fresh()->customer_unread_count)->toBe(2);

    // Customer view shows Admin A's real name, hides Admin B's real name, and marks messages read
    $this->actingAs($customer)
        ->get(route('customer.chat.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('messages', 3)
            ->where('messages.1.senderDisplayName', 'Admin Aisyah')
            ->where('messages.1.isSenderNameHidden', false)
            ->where('messages.2.senderDisplayName', 'Admin Kossuma Bogor')
            ->where('messages.2.isSenderNameHidden', true));

    expect($conversation->fresh()->customer_unread_count)->toBe(0);

    // Admin view still sees Admin B's real name with isSenderNameHidden flag
    $this->actingAs($adminA)
        ->get(route('admin.chat.index', ['conversation' => $conversation->id]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('messages.1.senderDisplayName', 'Admin Aisyah')
            ->where('messages.2.senderDisplayName', 'Admin Fatimah')
            ->where('messages.2.isSenderNameHidden', true));
});

test('admin can create, update, and delete quick chat templates for customer and admin', function () {
    $admin = createChatAdmin();
    $this->actingAs($admin);

    $this->from(route('admin.chat.index'))
        ->post(route('admin.chat.quick-replies.store'), [
            'audience' => ChatQuickReply::AUDIENCE_ADMIN,
            'label' => 'Konfirmasi pengiriman sore',
            'body' => 'Pesanan akan dikirim kurir koperasi sore ini pukul 15.00 WIB ya Kak.',
            'is_active' => true,
        ])
        ->assertRedirect(route('admin.chat.index'));

    $reply = ChatQuickReply::query()->where('label', 'Konfirmasi pengiriman sore')->firstOrFail();

    $this->from(route('admin.chat.index'))
        ->put(route('admin.chat.quick-replies.update', $reply), [
            'audience' => ChatQuickReply::AUDIENCE_CUSTOMER,
            'label' => 'Tanya pengiriman sore',
            'body' => 'Admin, apakah pesanan bisa dikirim sore ini?',
            'is_active' => true,
        ])
        ->assertRedirect(route('admin.chat.index'));

    $reply->refresh();
    expect($reply->audience)->toBe(ChatQuickReply::AUDIENCE_CUSTOMER)
        ->and($reply->label)->toBe('Tanya pengiriman sore');

    $this->from(route('admin.chat.index'))
        ->delete(route('admin.chat.quick-replies.destroy', $reply))
        ->assertRedirect(route('admin.chat.index'));

    $this->assertDatabaseMissing('chat_quick_replies', ['id' => $reply->id]);
});

test('customer can pre-select active product context with live promo price via chat page and floating widget', function () {
    $customer = createChatCustomer('Pelanggan Produk');
    $activeProduct = Product::factory()->create([
        'name' => 'Pempek Kapal Selam Frozen',
        'slug' => 'pempek-kapal-selam-frozen',
        'sku' => 'KSM-PMP-001',
        'price' => 45000,
        'original_price' => null,
        'stock' => 12,
        'is_active' => true,
        'is_preorder' => true,
        'preorder_days' => 2,
    ]);
    $inactiveProduct = Product::factory()->create([
        'name' => 'Produk Nonaktif',
        'is_active' => false,
    ]);

    $scheduledDiscount = ScheduledDiscount::factory()->fixedAmount(5000)->create([
        'is_active' => true,
    ]);
    $scheduledDiscount->products()->attach($activeProduct->id, [
        'quota_limit' => 20,
        'sold_count' => 0,
    ]);

    $this->actingAs($customer);

    $this->get(route('customer.chat.index', ['product' => $activeProduct->id]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('customer/chat/index')
            ->where('selectedProductContext.id', $activeProduct->id)
            ->where('selectedProductContext.name', 'Pempek Kapal Selam Frozen')
            ->where('selectedProductContext.slug', 'pempek-kapal-selam-frozen')
            ->where('selectedProductContext.price', 40000)
            ->where('selectedProductContext.originalPrice', 45000)
            ->where('selectedProductContext.isPreorder', true)
            ->where('selectedProductContext.preorderDays', 2));

    $this->getJson(route('customer.chat.widget', ['product' => $activeProduct->id]))
        ->assertOk()
        ->assertJsonPath('selectedProductContext.id', $activeProduct->id)
        ->assertJsonPath('selectedProductContext.price', 40000)
        ->assertJsonPath('selectedProductContext.originalPrice', 45000);

    $this->get(route('customer.chat.index', ['product' => $inactiveProduct->id]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('selectedProductContext', null));

    $this->getJson(route('customer.chat.widget', ['product' => 999999]))
        ->assertOk()
        ->assertJsonPath('selectedProductContext', null);
});

test('customer can send message with attached product reference and admin can view and search it in inbox', function () {
    $customer = createChatCustomer('Ibu Nisa');
    $otherCustomer = createChatCustomer('Ibu Rina');
    $admin = createChatAdmin('Admin Rara');

    $activeProduct = Product::factory()->create([
        'name' => 'Dimsum Ayam Jamur Isi 10',
        'slug' => 'dimsum-ayam-jamur-isi-10',
        'sku' => 'KSM-DMS-010',
        'price' => 38000,
        'original_price' => 42000,
        'stock' => 25,
        'is_active' => true,
    ]);
    $inactiveProduct = Product::factory()->create([
        'name' => 'Dimsum Arsip Lama',
        'is_active' => false,
    ]);

    $this->actingAs($customer);

    $this->postJson(route('customer.chat.messages.store'), [
        'attached_product_id' => $inactiveProduct->id,
    ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('attached_product_id');

    $this->postJson(route('customer.chat.messages.store'), [
        'attached_product_id' => 999999,
    ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('attached_product_id');

    $this->postJson(route('customer.chat.messages.store'), [
        'attached_product_id' => $activeProduct->id,
    ])
        ->assertCreated()
        ->assertJsonPath('messages.0.body', null)
        ->assertJsonPath('messages.0.attachedProduct.id', $activeProduct->id)
        ->assertJsonPath('messages.0.attachedProduct.name', 'Dimsum Ayam Jamur Isi 10')
        ->assertJsonPath('messages.0.attachedProduct.slug', 'dimsum-ayam-jamur-isi-10')
        ->assertJsonPath('messages.0.attachedProduct.price', 38000)
        ->assertJsonPath('messages.0.attachedProduct.originalPrice', 42000);

    $message = Message::query()->firstOrFail();
    $conversation = Conversation::query()->where('customer_id', $customer->id)->firstOrFail();

    expect($message->attached_product_id)->toBe($activeProduct->id)
        ->and($conversation->last_message_preview)->toBe('Menanyakan produk Dimsum Ayam Jamur Isi 10')
        ->and($conversation->admin_unread_count)->toBe(1);

    $this->actingAs($otherCustomer)
        ->post(route('customer.chat.messages.store'), [
            'body' => 'Halo admin, kapan toko buka?',
        ])
        ->assertRedirect(route('customer.chat.index'));

    $this->actingAs($admin)
        ->get(route('admin.chat.index', ['search' => 'Dimsum Ayam']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/chat/index')
            ->has('conversations', 1)
            ->where('conversations.0.id', $conversation->id)
            ->where('activeConversation.id', $conversation->id)
            ->where('messages.0.attachedProduct.id', $activeProduct->id)
            ->where('messages.0.attachedProduct.name', 'Dimsum Ayam Jamur Isi 10'));

    $this->actingAs($admin)
        ->get(route('admin.chat.index', ['search' => 'KSM-DMS-010']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('conversations', 1)
            ->where('conversations.0.id', $conversation->id));
});
