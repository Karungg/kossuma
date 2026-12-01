<?php

namespace App\Services\Payment;

use App\Contracts\Cart\CartServiceInterface;
use App\Contracts\Customer\CustomerAddressServiceInterface;
use App\Contracts\Notification\NotificationServiceInterface;
use App\Contracts\Payment\CheckoutServiceInterface;
use App\Contracts\Payment\MidtransClientInterface;
use App\Enums\Order\OrderStatus;
use App\Enums\Payment\PaymentAttemptStatus;
use App\Exceptions\Payment\MidtransApiException;
use App\Models\Cart\Cart;
use App\Models\Cart\CartItem;
use App\Models\Order\Order;
use App\Models\Order\OrderItem;
use App\Models\Payment\PaymentAttempt;
use App\Models\Payment\PaymentWebhookLog;
use App\Models\Product\Product;
use App\Models\Product\ProductImage;
use App\Models\User;
use App\Models\UserAddress;
use App\Notifications\Payment\LateSettlementAlertNotification;
use Carbon\CarbonInterface;
use DateTimeInterface;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

class CheckoutService implements CheckoutServiceInterface
{
    public const int SERVICE_FEE = 1000;

    /**
     * @var array<string, array{id: string, name: string, estimate: string, price: int, description: string, courier: string}>
     */
    private const array SHIPPING_OPTIONS = [
        'sameday' => [
            'id' => 'sameday',
            'name' => 'Kirim Hari yang Sama',
            'estimate' => 'Tiba hari ini (3–6 jam)',
            'price' => 12000,
            'description' => 'Kurir koperasi menjaga suhu makanan tetap segar',
            'courier' => 'Kurir Koperasi Kossuma (Kirim Hari yang Sama)',
        ],
        'instant' => [
            'id' => 'instant',
            'name' => 'Kirim Instan',
            'estimate' => 'Tiba dalam 1–2 jam',
            'price' => 20000,
            'description' => 'Pengantaran langsung ke alamat tujuan',
            'courier' => 'Kurir Koperasi Kossuma (Instan)',
        ],
        'pickup' => [
            'id' => 'pickup',
            'name' => 'Ambil Sendiri di Koperasi',
            'estimate' => 'Siap diambil hari ini',
            'price' => 0,
            'description' => 'Jl. Merdeka No. 22, Bogor Tengah',
            'courier' => 'Ambil Sendiri di Koperasi',
        ],
    ];

    /**
     * @var array<string, array{id: string, code: string, title: string, description: string, discountAmount: int, type: string, minPurchase: int}>
     */
    private const array VOUCHERS = [
        'v-diskon10k' => [
            'id' => 'v-diskon10k',
            'code' => 'DISKON10K',
            'title' => 'Potongan Belanja Rp10.000',
            'description' => 'Min. belanja Rp30.000 untuk seluruh produk Kossuma Bogor',
            'discountAmount' => 10000,
            'type' => 'subtotal',
            'minPurchase' => 30000,
        ],
        'v-gratisongkir' => [
            'id' => 'v-gratisongkir',
            'code' => 'GRATISONGKIR',
            'title' => 'Gratis Ongkos Kirim s.d. Rp15.000',
            'description' => 'Berlaku untuk pengantaran wilayah Kota & Kab. Bogor',
            'discountAmount' => 15000,
            'type' => 'shipping',
            'minPurchase' => 25000,
        ],
    ];

    public function __construct(
        public readonly CartServiceInterface $cartService,
        public readonly CustomerAddressServiceInterface $addressService,
        public readonly MidtransClientInterface $midtransClient,
        public readonly NotificationServiceInterface $notificationService,
    ) {}

    public function getCheckoutPageData(?User $user, ?string $guestToken = null): array
    {
        $cartData = $this->cartService->getCartViewData($user, $guestToken);
        $selectedItems = array_values(array_filter(
            $cartData['items'],
            static fn (array $item): bool => (bool) ($item['isSelected'] ?? false),
        ));

        $priceChangedCount = count(array_filter(
            $selectedItems,
            static fn (array $item): bool => (bool) ($item['priceChanged'] ?? false),
        ));

        return [
            'addresses' => $user instanceof User
                ? $this->addressService->listFormattedForUser($user)
                : [],
            'items' => array_map(
                static fn (array $item): array => [
                    'id' => (string) $item['id'],
                    'productId' => (int) $item['productId'],
                    'slug' => (string) $item['slug'],
                    'name' => (string) $item['name'],
                    'variant' => (string) $item['variant'],
                    'price' => (int) $item['price'],
                    'originalPrice' => $item['originalPrice'] !== null ? (int) $item['originalPrice'] : null,
                    'quantity' => (int) $item['quantity'],
                    'stock' => (int) $item['stock'],
                    'exceedsStock' => (bool) $item['exceedsStock'],
                    'priceChanged' => (bool) $item['priceChanged'],
                    'imageUrl' => (string) $item['imageUrl'],
                ],
                $selectedItems,
            ),
            'calculation' => [
                'selectedCount' => (int) $cartData['calculation']['selectedCount'],
                'selectedUnits' => (int) $cartData['calculation']['selectedUnits'],
                'originalItemsTotal' => (int) $cartData['calculation']['originalItemsTotal'],
                'discountTotal' => (int) $cartData['calculation']['discountTotal'],
                'subtotal' => (int) $cartData['calculation']['subtotal'],
                'hasBlockingSelectionIssue' => (bool) $cartData['calculation']['hasBlockingSelectionIssue'],
                'priceChangedCount' => $priceChangedCount,
            ],
            'shippingOptions' => array_values(array_map(
                static fn (array $option): array => [
                    'id' => $option['id'],
                    'name' => $option['name'],
                    'estimate' => $option['estimate'],
                    'price' => $option['price'],
                    'description' => $option['description'],
                ],
                self::SHIPPING_OPTIONS,
            )),
            'vouchers' => array_values(self::VOUCHERS),
            'serviceFee' => self::SERVICE_FEE,
            'idempotencyKey' => (string) Str::uuid(),
            'midtrans' => [
                'configured' => $this->midtransClient->isConfigured(),
                'isProduction' => $this->midtransClient->isProduction(),
            ],
        ];
    }

    public function placeOrder(User $user, array $data): Order
    {
        $idempotencyKey = trim((string) ($data['idempotency_key'] ?? ''));

        if ($idempotencyKey === '') {
            throw ValidationException::withMessages([
                'idempotency_key' => 'Kunci transaksi tidak valid. Silakan muat ulang halaman checkout.',
            ]);
        }

        $existingOrder = $this->findOrderByIdempotencyKey($user, $idempotencyKey);

        if ($existingOrder instanceof Order) {
            return $this->ensureOrderPaymentPreparedIfNeeded($existingOrder);
        }

        $shippingMethodKey = (string) ($data['shipping_method'] ?? '');
        $shippingOption = self::SHIPPING_OPTIONS[$shippingMethodKey] ?? null;

        if ($shippingOption === null) {
            throw ValidationException::withMessages([
                'shipping_method' => 'Metode pengiriman yang dipilih tidak tersedia.',
            ]);
        }

        $paymentMethod = (string) ($data['payment_method'] ?? '');

        if (! in_array($paymentMethod, ['midtrans', 'cod'], true)) {
            throw ValidationException::withMessages([
                'payment_method' => 'Metode pembayaran yang dipilih tidak tersedia.',
            ]);
        }

        if ($paymentMethod === 'midtrans' && ! $this->midtransClient->isConfigured()) {
            throw ValidationException::withMessages([
                'payment_method' => 'Pembayaran online Midtrans belum aktif di server. Silakan hubungi admin atau gunakan metode COD.',
            ]);
        }

        $voucherId = is_string($data['voucher_id'] ?? null) && trim($data['voucher_id']) !== ''
            ? trim($data['voucher_id'])
            : null;
        $voucher = $voucherId !== null ? (self::VOUCHERS[$voucherId] ?? null) : null;

        if ($voucherId !== null && $voucher === null) {
            throw ValidationException::withMessages([
                'voucher_id' => 'Kode voucher yang dipilih tidak valid.',
            ]);
        }

        $addressSnapshot = $this->resolveAddressSnapshot(
            $user,
            $shippingMethodKey,
            isset($data['user_address_id']) && is_numeric($data['user_address_id'])
                ? (int) $data['user_address_id']
                : null,
        );

        $customerNote = is_string($data['customer_note'] ?? null)
            ? trim($data['customer_note'])
            : null;
        $customerNote = $customerNote !== '' ? $customerNote : null;

        $lockKey = "checkout:order:{$user->id}:{$idempotencyKey}";
        $lock = Cache::lock($lockKey, 15);
        $acquired = false;

        try {
            $acquired = $lock->block(5);
        } catch (LockTimeoutException) {
            $existingOrder = $this->findOrderByIdempotencyKey($user, $idempotencyKey);

            if ($existingOrder instanceof Order) {
                return $this->ensureOrderPaymentPreparedIfNeeded($existingOrder);
            }

            throw ValidationException::withMessages([
                'checkout' => 'Pesanan Anda sedang diproses. Mohon tunggu sebentar lalu cek daftar pesanan.',
            ]);
        }

        try {
            $existingOrder = $this->findOrderByIdempotencyKey($user, $idempotencyKey);

            if ($existingOrder instanceof Order) {
                return $this->ensureOrderPaymentPreparedIfNeeded($existingOrder);
            }

            try {
                $order = DB::transaction(function () use (
                    $user,
                    $idempotencyKey,
                    $shippingOption,
                    $paymentMethod,
                    $voucher,
                    $addressSnapshot,
                    $customerNote,
                ): Order {
                    $duplicate = $this->findOrderByIdempotencyKey($user, $idempotencyKey);

                    if ($duplicate instanceof Order) {
                        return $duplicate;
                    }

                    $cart = Cart::query()
                        ->where('user_id', $user->id)
                        ->first();

                    if (! $cart instanceof Cart) {
                        throw ValidationException::withMessages([
                            'items' => 'Keranjang belanja Anda kosong. Silakan pilih produk terlebih dahulu.',
                        ]);
                    }

                    $selectedCartItems = $cart->items()
                        ->where('is_selected', true)
                        ->orderBy('product_id')
                        ->lockForUpdate()
                        ->get();

                    if ($selectedCartItems->isEmpty()) {
                        throw ValidationException::withMessages([
                            'items' => 'Tidak ada produk terpilih di keranjang untuk di-checkout.',
                        ]);
                    }

                    $productIds = $selectedCartItems
                        ->pluck('product_id')
                        ->map(static fn ($id): int => (int) $id)
                        ->unique()
                        ->sort()
                        ->values()
                        ->all();

                    // Lock products strictly in ascending ID order to prevent deadlocks under concurrent checkouts.
                    $lockedProducts = Product::query()
                        ->whereIn('id', $productIds)
                        ->with('primaryImage:id,product_id,image_path,alt,is_primary,sort_order')
                        ->orderBy('id')
                        ->lockForUpdate()
                        ->get()
                        ->keyBy('id');

                    $subtotal = 0;
                    $orderItemsPayload = [];

                    foreach ($selectedCartItems as $cartItem) {
                        if (! $cartItem instanceof CartItem) {
                            continue;
                        }

                        $product = $lockedProducts->get($cartItem->product_id);

                        if (! $product instanceof Product || ! $product->is_active) {
                            throw ValidationException::withMessages([
                                'items' => 'Salah satu produk di keranjang Anda sudah tidak tersedia.',
                            ]);
                        }

                        if ($product->stock < $cartItem->quantity) {
                            $message = $product->stock <= 0
                                ? "Maaf, stok {$product->name} baru saja habis."
                                : "Maaf, stok {$product->name} tersisa {$product->stock} dan tidak mencukupi jumlah pesanan Anda ({$cartItem->quantity}).";

                            throw ValidationException::withMessages([
                                'stock' => $message,
                            ]);
                        }

                        $lineSubtotal = $product->price * $cartItem->quantity;
                        $subtotal += $lineSubtotal;

                        $orderItemsPayload[] = [
                            'product' => $product,
                            'quantity' => $cartItem->quantity,
                            'subtotal' => $lineSubtotal,
                        ];
                    }

                    $shippingFee = $shippingOption['price'];
                    $voucherDiscount = $this->calculateVoucherDiscount($voucher, $subtotal, $shippingFee);
                    $serviceFee = self::SERVICE_FEE;
                    $totalAmount = max(0, $subtotal + $shippingFee - $voucherDiscount + $serviceFee);

                    if ($paymentMethod === 'midtrans' && $totalAmount < 1) {
                        throw ValidationException::withMessages([
                            'total' => 'Total tagihan pembayaran online tidak valid.',
                        ]);
                    }

                    foreach ($orderItemsPayload as $row) {
                        /** @var Product $product */
                        $product = $row['product'];
                        $product->decrement('stock', $row['quantity']);
                    }

                    $now = now();
                    $expiryMinutes = $this->getPaymentExpiryMinutes();
                    $isCod = $paymentMethod === 'cod';

                    $order = Order::query()->create([
                        'order_number' => $this->generateUniqueOrderNumber(),
                        'user_id' => $user->id,
                        'idempotency_key' => $idempotencyKey,
                        'status' => $isCod ? OrderStatus::Processing : OrderStatus::PendingPayment,
                        'payment_method' => $paymentMethod,
                        'payment_channel' => $isCod
                            ? 'Bayar di Tempat (COD)'
                            : 'Pembayaran Online (Midtrans)',
                        'payment_status' => $isCod ? 'unpaid' : PaymentAttemptStatus::CreatingPayment->value,
                        'payment_due_at' => $isCod ? null : $now->copy()->addMinutes($expiryMinutes),
                        'shipping_method' => $shippingOption['id'],
                        'shipping_courier' => $shippingOption['courier'],
                        'shipping_address_snapshot' => $addressSnapshot,
                        'subtotal' => $subtotal,
                        'shipping_fee' => $shippingFee,
                        'discount_amount' => $voucherDiscount,
                        'service_fee' => $serviceFee,
                        'total_amount' => $totalAmount,
                        'customer_note' => $customerNote,
                    ]);

                    foreach ($orderItemsPayload as $row) {
                        /** @var Product $product */
                        $product = $row['product'];
                        $primaryImage = $product->primaryImage;
                        $order->items()->create([
                            'product_id' => $product->id,
                            'product_name' => $product->name,
                            'product_slug' => $product->slug,
                            'product_image_path' => $primaryImage instanceof ProductImage ? $primaryImage->image_path : null,
                            'unit_label' => $product->unit_label ?? '1 Pack',
                            'price' => $product->price,
                            'original_price' => $product->original_price,
                            'quantity' => $row['quantity'],
                            'subtotal' => $row['subtotal'],
                        ]);
                    }

                    $order->statusHistories()->create([
                        'status' => $order->status->value,
                        'title' => $isCod
                            ? 'Pesanan COD dibuat dan diteruskan ke koperasi'
                            : 'Pesanan dibuat, menunggu pembayaran',
                        'description' => $isCod
                            ? 'Siapkan uang tunai sesuai total tagihan saat kurir tiba.'
                            : 'Selesaikan pembayaran sebelum batas waktu berakhir agar pesanan segera diproses.',
                        'location' => 'Sistem Kossuma Kota Bogor',
                        'actor_type' => 'customer',
                        'actor_id' => $user->id,
                        'occurred_at' => $now,
                    ]);

                    $cart->items()
                        ->whereIn('id', $selectedCartItems->pluck('id')->all())
                        ->delete();

                    return $order;
                });
            } catch (QueryException $exception) {
                $existingAfterRace = $this->findOrderByIdempotencyKey($user, $idempotencyKey);

                if ($existingAfterRace instanceof Order) {
                    return $this->ensureOrderPaymentPreparedIfNeeded($existingAfterRace);
                }

                throw $exception;
            }
        } finally {
            if ($acquired) {
                $lock->release();
            }
        }

        return $this->ensureOrderPaymentPreparedIfNeeded($order);
    }

    public function ensureActivePaymentAttempt(Order $order, bool $forceNew = false): PaymentAttempt
    {
        $order->loadMissing(['user', 'items', 'latestPaymentAttempt']);

        if ($order->payment_method !== 'midtrans') {
            throw ValidationException::withMessages([
                'payment' => 'Pesanan ini tidak menggunakan pembayaran online Midtrans.',
            ]);
        }

        if ($order->status !== OrderStatus::PendingPayment) {
            throw ValidationException::withMessages([
                'payment' => 'Status pesanan tidak lagi menunggu pembayaran.',
            ]);
        }

        if ($order->payment_due_at instanceof CarbonInterface && $order->payment_due_at->isPast()) {
            throw ValidationException::withMessages([
                'payment' => 'Batas waktu pembayaran untuk pesanan ini telah berakhir.',
            ]);
        }

        $latestAttempt = $order->latestPaymentAttempt;

        if (! $forceNew && $latestAttempt instanceof PaymentAttempt && $latestAttempt->hasUsableSnapToken()) {
            return $latestAttempt;
        }

        // Before issuing a new Snap token, verify whether the previous attempt was already settled on Midtrans.
        if (
            $latestAttempt instanceof PaymentAttempt
            && $latestAttempt->provider_order_id !== ''
            && in_array($latestAttempt->status, [
                PaymentAttemptStatus::AwaitingPayment,
                PaymentAttemptStatus::CreatingPayment,
                PaymentAttemptStatus::Failed,
            ], true)
        ) {
            try {
                $remoteStatus = $this->midtransClient->getTransactionStatus($latestAttempt->provider_order_id);

                if (is_array($remoteStatus)) {
                    $this->applyProviderStatusTransaction($order, $latestAttempt, $remoteStatus, 'pre_retry_sync');
                    $order->refresh();
                    $latestAttempt->refresh();

                    if ($order->status !== OrderStatus::PendingPayment) {
                        return $latestAttempt;
                    }
                }
            } catch (MidtransApiException) {
                // Proceed to create a fresh recoverable attempt when provider status cannot be reached.
            }
        }

        $expiryAt = $order->payment_due_at instanceof CarbonInterface
            ? $order->payment_due_at
            : now()->addMinutes($this->getPaymentExpiryMinutes());

        $attempt = DB::transaction(function () use ($order, $expiryAt): PaymentAttempt {
            /** @var Order $lockedOrder */
            $lockedOrder = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();

            $lockedOrder->paymentAttempts()
                ->whereIn('status', [
                    PaymentAttemptStatus::CreatingPayment->value,
                    PaymentAttemptStatus::AwaitingPayment->value,
                ])
                ->update([
                    'status' => PaymentAttemptStatus::Expired->value,
                    'failure_reason' => 'Digantikan oleh sesi pembayaran baru.',
                ]);

            $nextAttemptNumber = ((int) $lockedOrder->paymentAttempts()->max('attempt_number')) + 1;
            $providerOrderId = "{$lockedOrder->order_number}-{$nextAttemptNumber}";

            /** @var PaymentAttempt $createdAttempt */
            $createdAttempt = $lockedOrder->paymentAttempts()->create([
                'attempt_number' => $nextAttemptNumber,
                'provider' => 'midtrans_snap',
                'provider_order_id' => $providerOrderId,
                'gross_amount' => $lockedOrder->total_amount,
                'status' => PaymentAttemptStatus::CreatingPayment,
                'expires_at' => $expiryAt,
            ]);

            $lockedOrder->forceFill([
                'payment_status' => PaymentAttemptStatus::CreatingPayment->value,
                'midtrans_order_id' => $providerOrderId,
            ])->save();

            return $createdAttempt;
        });

        $payload = $this->buildMidtransSnapPayload($order, $attempt, $expiryAt);

        try {
            $snapResponse = $this->midtransClient->createSnapTransaction($payload);
        } catch (MidtransApiException $exception) {
            DB::transaction(function () use ($order, $attempt, $exception): void {
                $attempt->forceFill([
                    'status' => PaymentAttemptStatus::Failed,
                    'failure_reason' => Str::limit($exception->getMessage(), 250),
                ])->save();

                /** @var Order $lockedOrder */
                $lockedOrder = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();

                if ($lockedOrder->status === OrderStatus::PendingPayment) {
                    $lockedOrder->forceFill([
                        'payment_status' => PaymentAttemptStatus::Failed->value,
                    ])->save();
                }
            });

            throw $exception;
        }

        return DB::transaction(function () use ($order, $attempt, $snapResponse): PaymentAttempt {
            $attempt->forceFill([
                'status' => PaymentAttemptStatus::AwaitingPayment,
                'snap_token' => $snapResponse['token'],
                'redirect_url' => $snapResponse['redirect_url'],
                'failure_reason' => null,
            ])->save();

            /** @var Order $lockedOrder */
            $lockedOrder = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();

            if ($lockedOrder->status === OrderStatus::PendingPayment) {
                $lockedOrder->forceFill([
                    'payment_status' => PaymentAttemptStatus::AwaitingPayment->value,
                    'midtrans_order_id' => $attempt->provider_order_id,
                    'midtrans_snap_token' => $snapResponse['token'],
                    'midtrans_redirect_url' => $snapResponse['redirect_url'],
                ])->save();
            }

            return $attempt->fresh() ?? $attempt;
        });
    }

    public function getPaymentPageData(Order $order): array
    {
        $order->loadMissing(['items', 'latestPaymentAttempt']);
        $latestAttempt = $order->latestPaymentAttempt;
        $snapError = null;

        if (
            $order->payment_method === 'midtrans'
            && $order->status === OrderStatus::PendingPayment
            && (! $order->payment_due_at instanceof CarbonInterface || $order->payment_due_at->isFuture())
            && (! $latestAttempt instanceof PaymentAttempt || ! $latestAttempt->hasUsableSnapToken())
            && $this->midtransClient->isConfigured()
            && $order->payment_status !== PaymentAttemptStatus::Failed->value
        ) {
            try {
                $latestAttempt = $this->ensureActivePaymentAttempt($order);
                $order->refresh();
            } catch (MidtransApiException $exception) {
                $snapError = $exception->getMessage();
                $order->refresh();
                $latestAttempt = $order->latestPaymentAttempt()->first();
            }
        }

        $secondsRemaining = 0;

        if ($order->payment_due_at instanceof CarbonInterface && $order->status === OrderStatus::PendingPayment) {
            $secondsRemaining = max(0, (int) now()->diffInSeconds($order->payment_due_at, false));
        }

        $hasUsableSnap = $latestAttempt instanceof PaymentAttempt && $latestAttempt->hasUsableSnapToken();

        return [
            'order' => [
                'id' => $order->id,
                'orderNumber' => $order->order_number,
                'status' => $order->status->value,
                'statusLabel' => $order->status->label(),
                'paymentMethod' => $order->payment_method,
                'paymentChannel' => $order->payment_channel ?? ($order->payment_method === 'cod' ? 'Bayar di Tempat (COD)' : 'Pembayaran Online (Midtrans)'),
                'paymentStatus' => $order->payment_status,
                'paymentDueAt' => $order->payment_due_at?->toIso8601String(),
                'paymentDueAtLabel' => $this->formatIndonesianDate($order->payment_due_at, true),
                'secondsRemaining' => $secondsRemaining,
                'paidAtLabel' => $this->formatIndonesianDate($order->paid_at, true),
                'cancellationReason' => $order->cancellation_reason,
                'subtotal' => $order->subtotal,
                'shippingFee' => $order->shipping_fee,
                'discountAmount' => $order->discount_amount,
                'serviceFee' => $order->service_fee,
                'totalAmount' => $order->total_amount,
                'shippingCourier' => $order->shipping_courier ?? 'Kurir Koperasi Kossuma',
                'items' => $order->items->map(static fn (OrderItem $item): array => [
                    'id' => $item->id,
                    'productName' => $item->product_name,
                    'unitLabel' => $item->unit_label ?? '',
                    'price' => $item->price,
                    'quantity' => $item->quantity,
                    'subtotal' => $item->subtotal,
                ])->values()->all(),
            ],
            'payment' => [
                'providerOrderId' => $latestAttempt instanceof PaymentAttempt
                    ? $latestAttempt->provider_order_id
                    : $order->midtrans_order_id,
                'snapToken' => $hasUsableSnap ? $latestAttempt->snap_token : null,
                'redirectUrl' => $hasUsableSnap ? $latestAttempt->redirect_url : null,
                'attemptStatus' => $latestAttempt?->status->value,
                'failureReason' => $snapError ?? $latestAttempt?->failure_reason,
                'canOpenSnap' => $order->payment_method === 'midtrans'
                    && $order->status === OrderStatus::PendingPayment
                    && $hasUsableSnap,
                'canRetrySnap' => $order->payment_method === 'midtrans'
                    && $order->status === OrderStatus::PendingPayment
                    && (! $order->payment_due_at instanceof CarbonInterface || $order->payment_due_at->isFuture())
                    && ! $hasUsableSnap,
                'canSyncStatus' => $order->payment_method === 'midtrans'
                    && $order->status === OrderStatus::PendingPayment
                    && ($latestAttempt instanceof PaymentAttempt || $order->midtrans_order_id !== null),
            ],
            'midtrans' => [
                'clientKey' => $this->midtransClient->getClientKey(),
                'snapJsUrl' => $this->midtransClient->getSnapJsUrl(),
                'isProduction' => $this->midtransClient->isProduction(),
                'configured' => $this->midtransClient->isConfigured(),
            ],
        ];
    }

    public function syncPaymentStatusFromProvider(Order $order): Order
    {
        if ($order->payment_method !== 'midtrans') {
            return $order;
        }

        $attempt = $order->latestPaymentAttempt()->first();
        $providerOrderId = $attempt instanceof PaymentAttempt
            ? $attempt->provider_order_id
            : $order->midtrans_order_id;

        if (! is_string($providerOrderId) || $providerOrderId === '') {
            return $order;
        }

        $remoteStatus = $this->midtransClient->getTransactionStatus($providerOrderId);

        if ($remoteStatus === null) {
            if ($attempt instanceof PaymentAttempt) {
                $attempt->forceFill(['last_synced_at' => now()])->save();
            }

            return $order->fresh() ?? $order;
        }

        $this->applyProviderStatusTransaction($order, $attempt, $remoteStatus, 'status_sync');

        return $order->fresh() ?? $order;
    }

    public function handleMidtransNotification(array $payload): array
    {
        $providerOrderId = is_string($payload['order_id'] ?? null) ? trim($payload['order_id']) : '';
        $statusCode = is_string($payload['status_code'] ?? null) || is_int($payload['status_code'] ?? null)
            ? (string) $payload['status_code']
            : '';
        $rawGrossAmount = is_string($payload['gross_amount'] ?? null) || is_numeric($payload['gross_amount'] ?? null)
            ? (string) $payload['gross_amount']
            : '';
        $signatureKey = is_string($payload['signature_key'] ?? null) ? trim($payload['signature_key']) : '';
        $transactionId = is_string($payload['transaction_id'] ?? null) ? trim($payload['transaction_id']) : null;
        $transactionStatus = is_string($payload['transaction_status'] ?? null) ? strtolower(trim($payload['transaction_status'])) : null;
        $fraudStatus = is_string($payload['fraud_status'] ?? null) ? strtolower(trim($payload['fraud_status'])) : null;

        $sanitizedPayload = $this->midtransClient->sanitizePayloadForStorage($payload);
        $signatureValid = $this->midtransClient->verifyNotificationSignature(
            $providerOrderId,
            $statusCode,
            $rawGrossAmount,
            $signatureKey,
        );

        if (! $signatureValid) {
            $this->recordWebhookLog(
                providerOrderId: $providerOrderId !== '' ? $providerOrderId : null,
                providerTransactionId: $transactionId,
                transactionStatus: $transactionStatus,
                fraudStatus: $fraudStatus,
                statusCode: $statusCode !== '' ? $statusCode : null,
                signatureValid: false,
                processingResult: 'invalid_signature',
                sanitizedPayload: $sanitizedPayload,
            );

            return [
                'http_status' => 403,
                'result' => 'invalid_signature',
                'message' => 'Invalid Midtrans notification signature.',
            ];
        }

        if (str_starts_with($providerOrderId, 'payment_notif_test_')) {
            $this->recordWebhookLog(
                providerOrderId: $providerOrderId,
                providerTransactionId: $transactionId,
                transactionStatus: $transactionStatus,
                fraudStatus: $fraudStatus,
                statusCode: $statusCode,
                signatureValid: true,
                processingResult: 'test_notification',
                sanitizedPayload: $sanitizedPayload,
            );

            return [
                'http_status' => 200,
                'result' => 'test_notification',
                'message' => 'Midtrans test notification acknowledged.',
            ];
        }

        $attempt = PaymentAttempt::query()
            ->where('provider_order_id', $providerOrderId)
            ->first();

        $order = $attempt instanceof PaymentAttempt
            ? $attempt->order()->first()
            : Order::query()
                ->where('midtrans_order_id', $providerOrderId)
                ->orWhere('order_number', $providerOrderId)
                ->first();

        if (! $order instanceof Order) {
            $this->recordWebhookLog(
                providerOrderId: $providerOrderId !== '' ? $providerOrderId : null,
                providerTransactionId: $transactionId,
                transactionStatus: $transactionStatus,
                fraudStatus: $fraudStatus,
                statusCode: $statusCode !== '' ? $statusCode : null,
                signatureValid: true,
                processingResult: 'order_not_found',
                sanitizedPayload: $sanitizedPayload,
            );

            return [
                'http_status' => 404,
                'result' => 'order_not_found',
                'message' => 'Order not found for Midtrans notification.',
            ];
        }

        $processingResult = $this->applyProviderStatusTransaction($order, $attempt, $payload, 'webhook');

        $this->recordWebhookLog(
            providerOrderId: $providerOrderId,
            providerTransactionId: $transactionId,
            transactionStatus: $transactionStatus,
            fraudStatus: $fraudStatus,
            statusCode: $statusCode !== '' ? $statusCode : null,
            signatureValid: true,
            processingResult: $processingResult,
            sanitizedPayload: $sanitizedPayload,
        );

        return [
            'http_status' => 200,
            'result' => $processingResult,
            'message' => 'Notification processed.',
        ];
    }

    public function restoreOrderStockOnce(Order $order): bool
    {
        return DB::transaction(function () use ($order): bool {
            /** @var Order $lockedOrder */
            $lockedOrder = Order::query()
                ->whereKey($order->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedOrder->stock_restored_at !== null) {
                return false;
            }

            $items = $lockedOrder->items()
                ->whereNotNull('product_id')
                ->orderBy('product_id')
                ->get();

            $productIds = $items
                ->pluck('product_id')
                ->filter(static fn ($id): bool => is_numeric($id))
                ->map(static fn ($id): int => (int) $id)
                ->unique()
                ->sort()
                ->values()
                ->all();

            if ($productIds !== []) {
                $products = Product::query()
                    ->whereIn('id', $productIds)
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get()
                    ->keyBy('id');

                foreach ($items as $item) {
                    if ($item->product_id === null) {
                        continue;
                    }

                    $product = $products->get($item->product_id);

                    if ($product instanceof Product) {
                        $product->increment('stock', $item->quantity);
                    }
                }
            }

            $lockedOrder->forceFill([
                'stock_restored_at' => now(),
            ])->save();

            return true;
        });
    }

    public function cancelProviderTransactionIfPresent(Order $order): void
    {
        if ($order->payment_method !== 'midtrans' || ! $this->midtransClient->isConfigured()) {
            return;
        }

        $latestAttempt = $order->latestPaymentAttempt()->first();
        $providerOrderId = $latestAttempt instanceof PaymentAttempt
            ? $latestAttempt->provider_order_id
            : $order->midtrans_order_id;

        if (! is_string($providerOrderId) || $providerOrderId === '') {
            return;
        }

        $this->midtransClient->cancelTransaction($providerOrderId);
    }

    public function expireOverdueOrders(): int
    {
        $overdueOrders = Order::query()
            ->where('status', OrderStatus::PendingPayment->value)
            ->whereNotNull('payment_due_at')
            ->where('payment_due_at', '<=', now())
            ->orderBy('id')
            ->get();

        $expiredCount = 0;

        foreach ($overdueOrders as $order) {
            if ($order->payment_method === 'midtrans' && $this->midtransClient->isConfigured()) {
                try {
                    $order = $this->syncPaymentStatusFromProvider($order);
                } catch (MidtransApiException $exception) {
                    Log::warning('Failed to sync overdue Midtrans order before auto-expire.', [
                        'order_id' => $order->id,
                        'order_number' => $order->order_number,
                        'reason' => $exception->getMessage(),
                    ]);
                }
            }

            $order->refresh();

            if ($order->status !== OrderStatus::PendingPayment) {
                continue;
            }

            if ($order->payment_method === 'midtrans' && is_string($order->midtrans_order_id) && $order->midtrans_order_id !== '' && $this->midtransClient->isConfigured()) {
                $this->midtransClient->expireTransaction($order->midtrans_order_id);
            }

            $wasExpired = DB::transaction(function () use ($order): bool {
                /** @var Order $lockedOrder */
                $lockedOrder = Order::query()
                    ->whereKey($order->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                if ($lockedOrder->status !== OrderStatus::PendingPayment) {
                    return false;
                }

                $now = now();

                $lockedOrder->forceFill([
                    'status' => OrderStatus::Cancelled,
                    'payment_status' => PaymentAttemptStatus::Expired->value,
                    'cancellation_reason' => 'Batas waktu pembayaran telah berakhir.',
                    'cancelled_at' => $now,
                ])->save();

                $lockedOrder->paymentAttempts()
                    ->whereIn('status', [
                        PaymentAttemptStatus::CreatingPayment->value,
                        PaymentAttemptStatus::AwaitingPayment->value,
                    ])
                    ->update([
                        'status' => PaymentAttemptStatus::Expired->value,
                        'provider_status' => 'expire',
                        'last_synced_at' => $now,
                    ]);

                $this->restoreOrderStockOnce($lockedOrder);

                $lockedOrder->statusHistories()->create([
                    'status' => OrderStatus::Cancelled->value,
                    'title' => 'Pesanan dibatalkan otomatis',
                    'description' => 'Batas waktu pembayaran 24 jam telah berakhir dan stok produk dikembalikan.',
                    'location' => 'Sistem Kossuma Kota Bogor',
                    'actor_type' => 'system',
                    'actor_id' => null,
                    'occurred_at' => $now,
                ]);

                return true;
            });

            if ($wasExpired) {
                $expiredCount++;
            }
        }

        return $expiredCount;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function applyProviderStatusTransaction(
        Order $order,
        ?PaymentAttempt $attempt,
        array $payload,
        string $source,
    ): string {
        $transactionStatus = strtolower(trim((string) ($payload['transaction_status'] ?? '')));
        $fraudStatus = is_string($payload['fraud_status'] ?? null)
            ? strtolower(trim($payload['fraud_status']))
            : null;
        $paymentType = is_string($payload['payment_type'] ?? null)
            ? trim($payload['payment_type'])
            : null;
        $transactionId = is_string($payload['transaction_id'] ?? null)
            ? trim($payload['transaction_id'])
            : null;
        $rawGrossAmount = is_string($payload['gross_amount'] ?? null) || is_numeric($payload['gross_amount'] ?? null)
            ? (string) $payload['gross_amount']
            : null;

        $alertNotification = null;

        $result = DB::transaction(function () use (
            $order,
            $attempt,
            $payload,
            $source,
            $transactionStatus,
            $fraudStatus,
            $paymentType,
            $transactionId,
            $rawGrossAmount,
            &$alertNotification,
        ): string {
            /** @var Order $lockedOrder */
            $lockedOrder = Order::query()
                ->whereKey($order->id)
                ->lockForUpdate()
                ->firstOrFail();

            $lockedAttempt = $attempt instanceof PaymentAttempt
                ? PaymentAttempt::query()->whereKey($attempt->id)->lockForUpdate()->first()
                : $lockedOrder->latestPaymentAttempt()->lockForUpdate()->first();

            $latestAttemptId = $lockedOrder->paymentAttempts()->value('id');
            $isLatestAttempt = ! $lockedAttempt instanceof PaymentAttempt
                || $latestAttemptId === null
                || $lockedAttempt->id === (int) $latestAttemptId;

            $now = now();
            $channelLabel = $this->formatPaymentChannel($paymentType, $payload);
            $sanitizedMeta = $this->midtransClient->sanitizePayloadForStorage($payload);

            $isPaidSignal = $transactionStatus === 'settlement'
                || ($transactionStatus === 'capture' && $fraudStatus !== 'challenge' && $fraudStatus !== 'deny');
            $isChallengeSignal = $transactionStatus === 'capture' && $fraudStatus === 'challenge';
            $isPendingSignal = $transactionStatus === 'pending';
            $isTerminalFailureSignal = in_array($transactionStatus, ['expire', 'cancel', 'deny'], true)
                || ($transactionStatus === 'capture' && $fraudStatus === 'deny');
            $isRefundSignal = in_array($transactionStatus, ['refund', 'partial_refund'], true);

            if ($isPaidSignal) {
                $expectedAmount = $lockedOrder->total_amount;
                $paidAmount = $rawGrossAmount !== null ? (int) round((float) $rawGrossAmount) : $expectedAmount;

                if ($paidAmount !== $expectedAmount) {
                    $reason = "Nominal pembayaran Midtrans (Rp{$paidAmount}) tidak sesuai total pesanan (Rp{$expectedAmount}).";

                    $lockedOrder->statusHistories()->create([
                        'status' => $lockedOrder->status->value,
                        'title' => 'Peringatan selisih nominal pembayaran',
                        'description' => $reason,
                        'location' => 'Midtrans Payment Gateway',
                        'actor_type' => 'system',
                        'actor_id' => null,
                        'occurred_at' => $now,
                    ]);

                    $alertNotification = new LateSettlementAlertNotification(
                        orderId: $lockedOrder->id,
                        orderNumber: $lockedOrder->order_number,
                        providerTransactionId: $transactionId,
                        reason: $reason,
                    );

                    return 'amount_mismatch_alert';
                }

                if ($lockedOrder->payment_status === 'paid' || in_array($lockedOrder->status, [
                    OrderStatus::Processing,
                    OrderStatus::Shipped,
                    OrderStatus::Completed,
                ], true)) {
                    $this->syncAttemptFields($lockedAttempt, PaymentAttemptStatus::Paid, $transactionId, $paymentType, $transactionStatus, $fraudStatus, $sanitizedMeta, $now);

                    return 'ignored_duplicate';
                }

                if ($lockedOrder->status === OrderStatus::Cancelled) {
                    $this->syncAttemptFields($lockedAttempt, PaymentAttemptStatus::Paid, $transactionId, $paymentType, $transactionStatus, $fraudStatus, $sanitizedMeta, $now);

                    $lockedOrder->forceFill([
                        'midtrans_transaction_id' => $transactionId ?? $lockedOrder->midtrans_transaction_id,
                    ])->save();

                    $lockedOrder->statusHistories()->create([
                        'status' => OrderStatus::Cancelled->value,
                        'title' => 'Pembayaran diterima setelah pesanan dibatalkan',
                        'description' => 'Dana masuk melalui Midtrans setelah status pesanan dibatalkan. Tim admin Kossuma Bogor telah diberi notifikasi untuk tindak lanjut.',
                        'location' => 'Midtrans Payment Gateway',
                        'actor_type' => 'system',
                        'actor_id' => null,
                        'occurred_at' => $now,
                    ]);

                    $alertNotification = new LateSettlementAlertNotification(
                        orderId: $lockedOrder->id,
                        orderNumber: $lockedOrder->order_number,
                        providerTransactionId: $transactionId,
                    );

                    return 'late_settlement_alert';
                }

                $lockedOrder->forceFill([
                    'status' => OrderStatus::Processing,
                    'payment_status' => PaymentAttemptStatus::Paid->value,
                    'payment_channel' => $channelLabel ?? $lockedOrder->payment_channel,
                    'midtrans_transaction_id' => $transactionId ?? $lockedOrder->midtrans_transaction_id,
                    'paid_at' => $lockedOrder->paid_at ?? $now,
                ])->save();

                $this->syncAttemptFields($lockedAttempt, PaymentAttemptStatus::Paid, $transactionId, $paymentType, $transactionStatus, $fraudStatus, $sanitizedMeta, $now);

                $lockedOrder->statusHistories()->create([
                    'status' => OrderStatus::Processing->value,
                    'title' => 'Pembayaran berhasil diverifikasi',
                    'description' => 'Pembayaran melalui '.($channelLabel ?? 'Midtrans').' telah diterima ('.($source === 'webhook' ? 'notifikasi otomatis' : 'verifikasi status').'). Pesanan segera diproses.',
                    'location' => 'Midtrans Payment Gateway',
                    'actor_type' => 'system',
                    'actor_id' => null,
                    'occurred_at' => $now,
                ]);

                return 'processed';
            }

            if ($isChallengeSignal) {
                if ($this->isAlreadySettledOrAdvanced($lockedOrder)) {
                    return 'ignored_monotonic';
                }

                $lockedOrder->forceFill([
                    'payment_status' => 'challenge',
                    'payment_channel' => $channelLabel ?? $lockedOrder->payment_channel,
                    'midtrans_transaction_id' => $transactionId ?? $lockedOrder->midtrans_transaction_id,
                ])->save();

                $this->syncAttemptFields($lockedAttempt, PaymentAttemptStatus::AwaitingPayment, $transactionId, $paymentType, $transactionStatus, $fraudStatus, $sanitizedMeta, $now);

                $lockedOrder->statusHistories()->create([
                    'status' => $lockedOrder->status->value,
                    'title' => 'Pembayaran dalam pemeriksaan keamanan',
                    'description' => 'Transaksi sedang ditinjau oleh sistem keamanan Midtrans.',
                    'location' => 'Midtrans Payment Gateway',
                    'actor_type' => 'system',
                    'actor_id' => null,
                    'occurred_at' => $now,
                ]);

                return 'processed';
            }

            if ($isPendingSignal) {
                if ($this->isAlreadySettledOrAdvanced($lockedOrder) || $lockedOrder->status === OrderStatus::Cancelled) {
                    return 'ignored_monotonic';
                }

                $lockedOrder->forceFill([
                    'payment_status' => 'pending',
                    'payment_channel' => $channelLabel ?? $lockedOrder->payment_channel,
                    'midtrans_transaction_id' => $transactionId ?? $lockedOrder->midtrans_transaction_id,
                ])->save();

                $this->syncAttemptFields($lockedAttempt, PaymentAttemptStatus::AwaitingPayment, $transactionId, $paymentType, $transactionStatus, $fraudStatus, $sanitizedMeta, $now);

                return 'processed';
            }

            if ($isTerminalFailureSignal) {
                // Monotonic guard: NEVER downgrade a paid/processing/shipped/completed order.
                if ($this->isAlreadySettledOrAdvanced($lockedOrder)) {
                    return 'ignored_monotonic';
                }

                $attemptStatus = match ($transactionStatus) {
                    'expire' => PaymentAttemptStatus::Expired,
                    'cancel' => PaymentAttemptStatus::Cancelled,
                    default => PaymentAttemptStatus::Failed,
                };

                $this->syncAttemptFields($lockedAttempt, $attemptStatus, $transactionId, $paymentType, $transactionStatus, $fraudStatus, $sanitizedMeta, $now);

                if (! $isLatestAttempt) {
                    return 'ignored_stale_attempt';
                }

                if ($lockedOrder->status === OrderStatus::Cancelled) {
                    $this->restoreOrderStockOnce($lockedOrder);

                    return 'ignored_duplicate';
                }

                $reason = match ($transactionStatus) {
                    'expire' => 'Batas waktu pembayaran telah berakhir.',
                    'cancel' => 'Transaksi pembayaran dibatalkan.',
                    default => 'Pembayaran ditolak oleh penyedia pembayaran.',
                };

                $lockedOrder->forceFill([
                    'status' => OrderStatus::Cancelled,
                    'payment_status' => $attemptStatus->value,
                    'payment_channel' => $channelLabel ?? $lockedOrder->payment_channel,
                    'midtrans_transaction_id' => $transactionId ?? $lockedOrder->midtrans_transaction_id,
                    'cancellation_reason' => $reason,
                    'cancelled_at' => $lockedOrder->cancelled_at ?? $now,
                ])->save();

                $this->restoreOrderStockOnce($lockedOrder);

                $lockedOrder->statusHistories()->create([
                    'status' => OrderStatus::Cancelled->value,
                    'title' => $transactionStatus === 'expire'
                        ? 'Pembayaran kedaluwarsa'
                        : 'Pembayaran dibatalkan atau ditolak',
                    'description' => $reason.' Stok produk telah dikembalikan secara otomatis.',
                    'location' => 'Midtrans Payment Gateway',
                    'actor_type' => 'system',
                    'actor_id' => null,
                    'occurred_at' => $now,
                ]);

                return 'processed';
            }

            if ($isRefundSignal) {
                $lockedOrder->forceFill([
                    'payment_status' => $transactionStatus,
                    'midtrans_transaction_id' => $transactionId ?? $lockedOrder->midtrans_transaction_id,
                ])->save();

                $this->syncAttemptFields($lockedAttempt, PaymentAttemptStatus::Refunded, $transactionId, $paymentType, $transactionStatus, $fraudStatus, $sanitizedMeta, $now);

                $lockedOrder->statusHistories()->create([
                    'status' => $lockedOrder->status->value,
                    'title' => $transactionStatus === 'partial_refund'
                        ? 'Pengembalian dana sebagian dicatat'
                        : 'Pengembalian dana selesai diproses',
                    'description' => 'Status pengembalian dana diperbarui dari Midtrans.',
                    'location' => 'Midtrans Payment Gateway',
                    'actor_type' => 'system',
                    'actor_id' => null,
                    'occurred_at' => $now,
                ]);

                return 'processed';
            }

            return 'ignored_unknown_status';
        });

        if ($alertNotification instanceof LateSettlementAlertNotification) {
            try {
                $this->notificationService->notifyRole('Admin', $alertNotification);
            } catch (Throwable $exception) {
                Log::error('Failed to send late settlement alert notification to Admin.', [
                    'order_id' => $order->id,
                    'error' => $exception->getMessage(),
                ]);
            }
        }

        return $result;
    }

    /**
     * @param  array<string, mixed>  $sanitizedMeta
     */
    private function syncAttemptFields(
        ?PaymentAttempt $attempt,
        PaymentAttemptStatus $status,
        ?string $transactionId,
        ?string $paymentType,
        string $providerStatus,
        ?string $fraudStatus,
        array $sanitizedMeta,
        CarbonInterface $now,
    ): void {
        if (! $attempt instanceof PaymentAttempt) {
            return;
        }

        $attempt->forceFill([
            'status' => $status,
            'provider_transaction_id' => $transactionId ?? $attempt->provider_transaction_id,
            'payment_type' => $paymentType ?? $attempt->payment_type,
            'provider_status' => $providerStatus !== '' ? $providerStatus : $attempt->provider_status,
            'fraud_status' => $fraudStatus ?? $attempt->fraud_status,
            'last_synced_at' => $now,
            'metadata' => $sanitizedMeta,
        ])->save();
    }

    private function isAlreadySettledOrAdvanced(Order $order): bool
    {
        return $order->payment_status === 'paid'
            || in_array($order->status, [
                OrderStatus::Processing,
                OrderStatus::Shipped,
                OrderStatus::Completed,
            ], true);
    }

    /**
     * @return array<string, mixed>
     */
    private function buildMidtransSnapPayload(Order $order, PaymentAttempt $attempt, CarbonInterface $expiryAt): array
    {
        $order->loadMissing(['user', 'items']);

        $itemDetails = [];

        foreach ($order->items as $item) {
            $itemDetails[] = [
                'id' => 'PROD-'.($item->product_id ?? $item->id),
                'price' => $item->price,
                'quantity' => $item->quantity,
                'name' => Str::limit($item->product_name, 47, '...'),
            ];
        }

        if ($order->shipping_fee > 0) {
            $itemDetails[] = [
                'id' => 'SHIPPING',
                'price' => $order->shipping_fee,
                'quantity' => 1,
                'name' => Str::limit('Ongkos Kirim ('.($order->shipping_courier ?? 'Kurir').')', 47, '...'),
            ];
        }

        if ($order->service_fee > 0) {
            $itemDetails[] = [
                'id' => 'SERVICE-FEE',
                'price' => $order->service_fee,
                'quantity' => 1,
                'name' => 'Biaya Layanan',
            ];
        }

        if ($order->discount_amount > 0) {
            $itemDetails[] = [
                'id' => 'VOUCHER-DISCOUNT',
                'price' => -$order->discount_amount,
                'quantity' => 1,
                'name' => 'Potongan Voucher',
            ];
        }

        // Mathematical guarantee: sum(price * qty) === gross_amount to prevent Midtrans HTTP 400.
        $itemsSum = array_reduce(
            $itemDetails,
            static fn (int $carry, array $row): int => $carry + ((int) $row['price'] * (int) $row['quantity']),
            0,
        );

        if ($itemsSum !== $order->total_amount) {
            $itemDetails = [[
                'id' => $order->order_number,
                'price' => $order->total_amount,
                'quantity' => 1,
                'name' => Str::limit("Pesanan {$order->order_number}", 47, '...'),
            ]];
        }

        $address = $order->shipping_address_snapshot;
        $orderUser = $order->user;
        $fallbackName = $orderUser instanceof User ? $orderUser->name : 'Pelanggan Kossuma';
        $fallbackPhone = $orderUser instanceof User ? ($orderUser->phone ?? '') : '';
        $fallbackEmail = $orderUser instanceof User ? $orderUser->email : '';
        $recipientName = is_string($address['recipientName'] ?? null) && trim($address['recipientName']) !== ''
            ? trim($address['recipientName'])
            : $fallbackName;
        $phone = is_string($address['phone'] ?? null) && trim($address['phone']) !== ''
            ? trim($address['phone'])
            : $fallbackPhone;

        $nowJakarta = now('Asia/Jakarta');
        $remainingMinutes = max(15, (int) ceil($nowJakarta->diffInSeconds($expiryAt, false) / 60));

        $payload = [
            'transaction_details' => [
                'order_id' => $attempt->provider_order_id,
                'gross_amount' => $order->total_amount,
            ],
            'item_details' => $itemDetails,
            'customer_details' => [
                'first_name' => Str::limit($recipientName, 45, ''),
                'email' => $fallbackEmail,
                'phone' => Str::limit($phone, 20, ''),
                'shipping_address' => [
                    'first_name' => Str::limit($recipientName, 45, ''),
                    'phone' => Str::limit($phone, 20, ''),
                    'address' => Str::limit((string) ($address['fullAddress'] ?? 'Kota Bogor'), 190, ''),
                    'city' => Str::limit((string) ($address['city'] ?? 'Kota Bogor'), 50, ''),
                    'postal_code' => Str::limit((string) ($address['postalCode'] ?? ''), 10, ''),
                    'country_code' => 'IDN',
                ],
            ],
            'expiry' => [
                'start_time' => $nowJakarta->format('Y-m-d H:i:s O'),
                'unit' => 'minutes',
                'duration' => $remainingMinutes,
            ],
            'callbacks' => [
                'finish' => route('checkout.payment.show', ['order' => $order->id, 'from' => 'midtrans']),
            ],
        ];

        $enabledPayments = config('services.midtrans.enabled_payments', []);

        if (is_array($enabledPayments) && $enabledPayments !== []) {
            $payload['enabled_payments'] = array_values(array_map('strval', $enabledPayments));
        }

        return $payload;
    }

    private function ensureOrderPaymentPreparedIfNeeded(Order $order): Order
    {
        if (
            $order->payment_method !== 'midtrans'
            || $order->status !== OrderStatus::PendingPayment
            || ! $this->midtransClient->isConfigured()
        ) {
            return $order->fresh() ?? $order;
        }

        $latestAttempt = $order->latestPaymentAttempt()->first();

        if ($latestAttempt instanceof PaymentAttempt && $latestAttempt->hasUsableSnapToken()) {
            return $order->fresh() ?? $order;
        }

        try {
            $this->ensureActivePaymentAttempt($order);
        } catch (MidtransApiException) {
            // Order is already safely committed and recoverable on the payment page.
        }

        return $order->fresh() ?? $order;
    }

    private function findOrderByIdempotencyKey(User $user, string $idempotencyKey): ?Order
    {
        return Order::query()
            ->where('user_id', $user->id)
            ->where('idempotency_key', $idempotencyKey)
            ->first();
    }

    /**
     * @return array<string, string>
     */
    private function resolveAddressSnapshot(User $user, string $shippingMethod, ?int $addressId): array
    {
        if ($addressId !== null) {
            $address = $user->addresses()->whereKey($addressId)->first();

            if (! $address instanceof UserAddress) {
                throw ValidationException::withMessages([
                    'user_address_id' => 'Alamat pengiriman tidak ditemukan pada akun Anda.',
                ]);
            }

            return [
                'label' => $address->label,
                'recipientName' => $address->recipient_name,
                'phone' => $address->phone,
                'fullAddress' => $address->full_address,
                'district' => $address->district,
                'city' => $address->city,
                'postalCode' => $address->postal_code ?? '',
                'courierNote' => $address->courier_note ?? '',
            ];
        }

        if ($shippingMethod === 'pickup') {
            return [
                'label' => 'Ambil Sendiri di Koperasi',
                'recipientName' => $user->name,
                'phone' => $user->phone ?? '',
                'fullAddress' => 'Jl. Merdeka No. 22, Bogor Tengah',
                'district' => 'Bogor Tengah',
                'city' => 'Kota Bogor, Jawa Barat',
                'postalCode' => '16114',
                'courierNote' => 'Pengambilan langsung di Kantor Koperasi Kossuma Bogor',
            ];
        }

        throw ValidationException::withMessages([
            'user_address_id' => 'Pilih alamat pengiriman terlebih dahulu sebelum melanjutkan pembayaran.',
        ]);
    }

    /**
     * @param  array{id: string, code: string, title: string, description: string, discountAmount: int, type: string, minPurchase: int}|null  $voucher
     */
    private function calculateVoucherDiscount(?array $voucher, int $subtotal, int $shippingFee): int
    {
        if ($voucher === null || $subtotal < $voucher['minPurchase']) {
            return 0;
        }

        if ($voucher['type'] === 'shipping') {
            return min($shippingFee, $voucher['discountAmount']);
        }

        return min($subtotal, $voucher['discountAmount']);
    }

    private function generateUniqueOrderNumber(): string
    {
        $dateSegment = now('Asia/Jakarta')->format('Ymd');

        for ($attempt = 0; $attempt < 10; $attempt++) {
            $suffix = str_pad((string) random_int(100000, 999999), 6, '0', STR_PAD_LEFT);
            $candidate = "KSM-{$dateSegment}-{$suffix}";

            if (! Order::query()->where('order_number', $candidate)->exists()) {
                return $candidate;
            }
        }

        return 'KSM-'.$dateSegment.'-'.strtoupper(Str::random(6));
    }

    private function getPaymentExpiryMinutes(): int
    {
        return max(15, (int) config('services.midtrans.payment_expiry_minutes', 1440));
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function formatPaymentChannel(?string $paymentType, array $payload): ?string
    {
        if ($paymentType === null || $paymentType === '') {
            return null;
        }

        if ($paymentType === 'bank_transfer') {
            $vaNumbers = $payload['va_numbers'] ?? null;

            if (is_array($vaNumbers) && isset($vaNumbers[0]['bank']) && is_string($vaNumbers[0]['bank'])) {
                $bank = strtoupper(trim($vaNumbers[0]['bank']));

                return "Virtual Account {$bank}";
            }

            if (isset($payload['permata_va_number'])) {
                return 'Virtual Account Permata';
            }

            return 'Transfer Virtual Account';
        }

        return match ($paymentType) {
            'qris' => 'QRIS',
            'gopay' => 'GoPay',
            'shopeepay' => 'ShopeePay',
            'echannel' => 'Mandiri Bill Payment',
            'permata' => 'Virtual Account Permata',
            'credit_card' => 'Kartu Kredit / Debit',
            'cstore' => is_string($payload['store'] ?? null)
                ? ucfirst((string) $payload['store'])
                : 'Gerai Retail',
            'akulaku' => 'Akulaku',
            'kredivo' => 'Kredivo',
            default => ucwords(str_replace('_', ' ', $paymentType)),
        };
    }

    /**
     * @param  array<string, mixed>  $sanitizedPayload
     */
    private function recordWebhookLog(
        ?string $providerOrderId,
        ?string $providerTransactionId,
        ?string $transactionStatus,
        ?string $fraudStatus,
        ?string $statusCode,
        bool $signatureValid,
        string $processingResult,
        array $sanitizedPayload,
    ): void {
        PaymentWebhookLog::query()->create([
            'provider' => 'midtrans',
            'provider_order_id' => $providerOrderId,
            'provider_transaction_id' => $providerTransactionId,
            'transaction_status' => $transactionStatus,
            'fraud_status' => $fraudStatus,
            'status_code' => $statusCode,
            'signature_valid' => $signatureValid,
            'processing_result' => $processingResult,
            'payload' => $sanitizedPayload,
            'received_at' => now(),
        ]);
    }

    private function formatIndonesianDate(?DateTimeInterface $date, bool $withTime): string
    {
        if (! $date instanceof DateTimeInterface) {
            return '';
        }

        $monthLabel = match ((int) $date->format('n')) {
            1 => 'Jan',
            2 => 'Feb',
            3 => 'Mar',
            4 => 'Apr',
            5 => 'Mei',
            6 => 'Jun',
            7 => 'Jul',
            8 => 'Agu',
            9 => 'Sep',
            10 => 'Okt',
            11 => 'Nov',
            12 => 'Des',
        };

        $datePart = $date->format('d').' '.$monthLabel.' '.$date->format('Y');

        if (! $withTime) {
            return $datePart;
        }

        return $datePart.', '.$date->format('H:i').' WIB';
    }
}
