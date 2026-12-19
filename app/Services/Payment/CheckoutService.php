<?php

namespace App\Services\Payment;

use App\Contracts\Cart\CartServiceInterface;
use App\Contracts\Customer\CustomerAddressServiceInterface;
use App\Contracts\Notification\NotificationServiceInterface;
use App\Contracts\OfficeSetting\OfficeSettingServiceInterface;
use App\Contracts\Payment\CheckoutServiceInterface;
use App\Contracts\Payment\PaymentGatewayInterface;
use App\Contracts\Promotion\PricingEngineServiceInterface;
use App\Contracts\Promotion\VoucherServiceInterface;
use App\Contracts\Shipping\ShippingServiceInterface;
use App\Enums\Order\OrderStatus;
use App\Enums\Payment\NormalizedPaymentStatus;
use App\Enums\Payment\PaymentAttemptStatus;
use App\Enums\Payment\PaymentChannel;
use App\Exceptions\Payment\PaymentGatewayException;
use App\Models\Cart\Cart;
use App\Models\Order\Order;
use App\Models\Order\OrderItem;
use App\Models\Payment\PaymentAttempt;
use App\Models\Payment\PaymentWebhookLog;
use App\Models\Product\Product;
use App\Models\Product\ProductImage;
use App\Models\User;
use App\Models\UserAddress;
use App\Notifications\Payment\LateSettlementAlertNotification;
use App\Services\Payment\Drivers\MockPaymentGateway;
use App\Services\Payment\DTO\NormalizedPaymentEvent;
use App\Services\Payment\DTO\PaymentCheckoutPayload;
use App\Services\Shipping\ShippingService;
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

    public function __construct(
        public readonly CartServiceInterface $cartService,
        public readonly CustomerAddressServiceInterface $addressService,
        public readonly PaymentGatewayManager $gatewayManager,
        public readonly NotificationServiceInterface $notificationService,
        public readonly OfficeSettingServiceInterface $officeSettingService,
        public readonly PricingEngineServiceInterface $pricingEngine,
        public readonly VoucherServiceInterface $voucherService,
        public readonly ShippingServiceInterface $shippingService,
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

        $gateway = $this->gatewayManager->driver();
        $defaultAddress = null;
        $selectedCartItemModels = [];

        if ($user instanceof User) {
            $defaultAddress = UserAddress::query()
                ->where('user_id', $user->id)
                ->orderByDesc('is_default')
                ->latest('id')
                ->first();

            $cart = Cart::query()
                ->where('user_id', $user->id)
                ->first();

            if ($cart instanceof Cart) {
                $selectedCartItemModels = $cart->items()
                    ->where('is_selected', true)
                    ->with(['product'])
                    ->get()
                    ->all();
            }
        }

        $shippingOptions = $this->shippingService->getCheckoutShippingOptions(
            user: $user,
            address: $defaultAddress,
            cartItems: $selectedCartItemModels,
        );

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
            'shippingOptions' => $shippingOptions,
            'vouchers' => $this->voucherService->listAvailableForCheckout($user),
            'serviceFee' => self::SERVICE_FEE,
            'idempotencyKey' => (string) Str::uuid(),
            'paymentGateway' => $gateway->frontendConfig(),
            'paymentChannels' => array_map(
                static fn (PaymentChannel $channel): array => $channel->toOptionArray(),
                $gateway->supportedChannels(),
            ),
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

        $shippingMethodKey = strtolower(trim((string) ($data['shipping_method'] ?? '')));

        if (preg_match('/^[a-z0-9_]+:[a-z0-9_-]+$/', $shippingMethodKey) !== 1) {
            throw ValidationException::withMessages([
                'shipping_method' => 'Metode pengiriman yang dipilih tidak tersedia.',
            ]);
        }

        $paymentMethod = (string) ($data['payment_method'] ?? '');

        if (! in_array($paymentMethod, ['online', 'cod'], true)) {
            throw ValidationException::withMessages([
                'payment_method' => 'Metode pembayaran yang dipilih tidak tersedia.',
            ]);
        }

        $activeGateway = null;
        $selectedChannel = null;

        if ($paymentMethod === 'online') {
            $activeGateway = $this->gatewayManager->driver();

            if (! $activeGateway->isConfigured()) {
                throw ValidationException::withMessages([
                    'payment_method' => 'Pembayaran online belum aktif di server. Silakan hubungi admin atau gunakan metode COD.',
                ]);
            }

            $rawChannel = is_string($data['payment_channel'] ?? null)
                ? strtolower(trim($data['payment_channel']))
                : '';

            if ($rawChannel !== '') {
                $selectedChannel = PaymentChannel::tryFrom($rawChannel);
                $supportedChannels = $activeGateway->supportedChannels();

                if (
                    ! $selectedChannel instanceof PaymentChannel
                    || ($supportedChannels !== [] && ! in_array($selectedChannel, $supportedChannels, true))
                ) {
                    throw ValidationException::withMessages([
                        'payment_channel' => 'Kanal pembayaran yang dipilih tidak tersedia saat ini.',
                    ]);
                }
            }
        }

        $voucherCode = is_string($data['voucher_code'] ?? null) && trim($data['voucher_code']) !== ''
            ? strtoupper(trim($data['voucher_code']))
            : null;

        ['address' => $resolvedAddress, 'snapshot' => $addressSnapshot] = $this->resolveAddressAndSnapshot(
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

            $cartForQuote = Cart::query()
                ->where('user_id', $user->id)
                ->first();

            if (! $cartForQuote instanceof Cart) {
                throw ValidationException::withMessages([
                    'items' => 'Keranjang belanja Anda kosong. Silakan pilih produk terlebih dahulu.',
                ]);
            }

            $selectedItemsForQuote = $cartForQuote->items()
                ->where('is_selected', true)
                ->with(['product'])
                ->get();

            if ($selectedItemsForQuote->isEmpty()) {
                throw ValidationException::withMessages([
                    'items' => 'Tidak ada produk terpilih di keranjang untuk di-checkout.',
                ]);
            }

            $shippingRate = $this->shippingService->resolveRateForCheckout(
                user: $user,
                address: $resolvedAddress,
                cartItems: $selectedItemsForQuote,
                shippingMethodId: $shippingMethodKey,
            );

            try {
                $order = DB::transaction(function () use (
                    $user,
                    $idempotencyKey,
                    $shippingRate,
                    $paymentMethod,
                    $activeGateway,
                    $selectedChannel,
                    $voucherCode,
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

                    $resolvedPrices = $this->pricingEngine->resolveForProducts($lockedProducts->values());

                    $subtotal = 0;
                    $hasPreorder = false;
                    $maxPreorderDays = 0;
                    $orderItemsPayload = [];
                    $scheduledDiscountConsumptions = [];

                    foreach ($selectedCartItems as $cartItem) {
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

                        $pricing = $resolvedPrices[$product->id] ?? [
                            'effectivePrice' => $product->price,
                            'originalPrice' => $product->original_price,
                            'discountPercent' => 0,
                            'isOnDiscount' => false,
                            'scheduledDiscountId' => null,
                            'scheduledDiscountName' => null,
                        ];

                        $effectivePrice = $pricing['effectivePrice'];
                        $lineSubtotal = $effectivePrice * $cartItem->quantity;
                        $subtotal += $lineSubtotal;

                        if ($product->is_preorder) {
                            $hasPreorder = true;
                            $maxPreorderDays = max($maxPreorderDays, (int) ($product->preorder_days ?? 1));
                        }

                        if ($pricing['scheduledDiscountId'] !== null) {
                            $scheduledDiscountConsumptions[] = [
                                'scheduled_discount_id' => $pricing['scheduledDiscountId'],
                                'product_id' => $product->id,
                                'quantity' => $cartItem->quantity,
                            ];
                        }

                        $orderItemsPayload[] = [
                            'product' => $product,
                            'price' => $effectivePrice,
                            'original_price' => $pricing['originalPrice'],
                            'scheduled_discount_id' => $pricing['scheduledDiscountId'],
                            'quantity' => $cartItem->quantity,
                            'subtotal' => $lineSubtotal,
                        ];
                    }

                    $this->pricingEngine->consumeQuotaForOrderItems($scheduledDiscountConsumptions);

                    $shippingFee = $shippingRate->price;
                    $serviceFee = self::SERVICE_FEE;

                    foreach ($orderItemsPayload as $row) {
                        /** @var Product $product */
                        $product = $row['product'];
                        $product->decrement('stock', $row['quantity']);
                    }

                    $now = now();
                    $expiryMinutes = $this->getPaymentExpiryMinutes();
                    $isCod = $paymentMethod === 'cod';
                    $estimatedDispatchDate = $hasPreorder
                        ? $now->copy()->setTimezone('Asia/Jakarta')->addDays(max(1, $maxPreorderDays))->toDateString()
                        : null;

                    $order = Order::query()->create([
                        'order_number' => $this->generateUniqueOrderNumber(),
                        'user_id' => $user->id,
                        'idempotency_key' => $idempotencyKey,
                        'status' => $isCod ? OrderStatus::Processing : OrderStatus::PendingPayment,
                        'has_preorder' => $hasPreorder,
                        'estimated_dispatch_date' => $estimatedDispatchDate,
                        'payment_method' => $paymentMethod,
                        'payment_provider' => $activeGateway?->key(),
                        'payment_channel' => $isCod
                            ? 'Bayar di Tempat (COD)'
                            : ($selectedChannel instanceof PaymentChannel
                                ? $selectedChannel->label()
                                : 'Pembayaran Online'),
                        'payment_status' => $isCod ? 'unpaid' : PaymentAttemptStatus::CreatingPayment->value,
                        'payment_due_at' => $isCod ? null : $now->copy()->addMinutes($expiryMinutes),
                        'shipping_method' => $shippingRate->id,
                        'shipping_provider' => $shippingRate->provider,
                        'shipping_courier_code' => $shippingRate->courierCode,
                        'shipping_service_code' => $shippingRate->serviceCode,
                        'shipping_courier' => $shippingRate->courier,
                        'shipping_address_snapshot' => $addressSnapshot,
                        'subtotal' => $subtotal,
                        'shipping_fee' => $shippingFee,
                        'discount_amount' => 0,
                        'service_fee' => $serviceFee,
                        'total_amount' => max(0, $subtotal + $shippingFee + $serviceFee),
                        'customer_note' => $customerNote,
                    ]);

                    $voucherDiscount = 0;

                    if ($voucherCode !== null) {
                        $redeemed = $this->voucherService->redeemForOrder(
                            code: $voucherCode,
                            user: $user,
                            order: $order,
                            subtotal: $subtotal,
                            shippingFee: $shippingFee,
                            at: $now,
                        );
                        $voucherDiscount = $redeemed['discountAmount'];
                        $totalAmount = max(0, $subtotal + $shippingFee - $voucherDiscount + $serviceFee);

                        $order->forceFill([
                            'voucher_id' => $redeemed['voucher']->id,
                            'voucher_code' => $redeemed['voucher']->code,
                            'discount_amount' => $voucherDiscount,
                            'total_amount' => $totalAmount,
                        ])->save();
                    } else {
                        $totalAmount = max(0, $subtotal + $shippingFee + $serviceFee);
                    }

                    if ($paymentMethod === 'online' && $totalAmount < 1) {
                        throw ValidationException::withMessages([
                            'total' => 'Total tagihan pembayaran online tidak valid.',
                        ]);
                    }

                    foreach ($orderItemsPayload as $row) {
                        /** @var Product $product */
                        $product = $row['product'];
                        $primaryImage = $product->primaryImage;
                        $order->items()->create([
                            'product_id' => $product->id,
                            'scheduled_discount_id' => $row['scheduled_discount_id'],
                            'product_name' => $product->name,
                            'product_slug' => $product->slug,
                            'product_image_path' => $primaryImage instanceof ProductImage ? $primaryImage->image_path : null,
                            'unit_label' => $product->unit_label ?? '1 Pack',
                            'price' => $row['price'],
                            'original_price' => $row['original_price'],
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

    public function ensureActivePaymentAttempt(
        Order $order,
        bool $forceNew = false,
        ?PaymentChannel $selectedChannel = null,
    ): PaymentAttempt {
        $order->loadMissing(['user', 'items', 'latestPaymentAttempt']);

        if (! $order->isOnlinePayment()) {
            throw ValidationException::withMessages([
                'payment' => 'Pesanan ini tidak menggunakan pembayaran online.',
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

        if (! $forceNew && $latestAttempt instanceof PaymentAttempt && $latestAttempt->hasUsableSession()) {
            return $latestAttempt;
        }

        $gateway = $this->resolveGatewayForOrder($order, $latestAttempt);

        if ($selectedChannel instanceof PaymentChannel) {
            $supportedChannels = $gateway->supportedChannels();

            if ($supportedChannels !== [] && ! in_array($selectedChannel, $supportedChannels, true)) {
                throw ValidationException::withMessages([
                    'payment_channel' => 'Kanal pembayaran yang dipilih tidak tersedia pada gateway ini.',
                ]);
            }
        }

        $effectiveChannel = $selectedChannel ?? PaymentChannel::fromLabel($order->payment_channel);

        // Before issuing a new payment session, verify whether the previous attempt was already settled on the provider.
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
                $remoteEvent = $gateway->getPaymentStatus($latestAttempt->provider_order_id);

                if ($remoteEvent instanceof NormalizedPaymentEvent) {
                    $this->applyNormalizedPaymentEvent($order, $latestAttempt, $remoteEvent, 'pre_retry_sync');
                    $order->refresh();
                    $latestAttempt->refresh();

                    if ($order->status !== OrderStatus::PendingPayment) {
                        return $latestAttempt;
                    }
                }
            } catch (PaymentGatewayException) {
                // Proceed to create a fresh recoverable attempt when provider status cannot be reached.
            }
        }

        $expiryAt = $order->payment_due_at instanceof CarbonInterface
            ? $order->payment_due_at
            : now()->addMinutes($this->getPaymentExpiryMinutes());

        $attempt = DB::transaction(function () use ($order, $gateway, $expiryAt, $effectiveChannel, $selectedChannel): PaymentAttempt {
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
                'provider' => $gateway->key(),
                'provider_order_id' => $providerOrderId,
                'gross_amount' => $lockedOrder->total_amount,
                'status' => PaymentAttemptStatus::CreatingPayment,
                'expires_at' => $expiryAt,
                'metadata' => $effectiveChannel instanceof PaymentChannel
                    ? ['selected_channel' => $effectiveChannel->value]
                    : null,
            ]);

            $orderUpdates = [
                'payment_provider' => $gateway->key(),
                'payment_status' => PaymentAttemptStatus::CreatingPayment->value,
                'payment_reference' => $providerOrderId,
            ];

            if ($selectedChannel instanceof PaymentChannel) {
                $orderUpdates['payment_channel'] = $selectedChannel->label();
            }

            $lockedOrder->forceFill($orderUpdates)->save();

            return $createdAttempt;
        });

        $payload = $this->buildCheckoutPayload($order, $attempt, $expiryAt, $effectiveChannel);

        try {
            $session = $gateway->createPaymentSession($payload);
        } catch (PaymentGatewayException $exception) {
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

        return DB::transaction(function () use ($order, $attempt, $session): PaymentAttempt {
            $attempt->forceFill([
                'status' => PaymentAttemptStatus::AwaitingPayment,
                'provider_transaction_id' => $session->providerTransactionId ?? $attempt->provider_transaction_id,
                'client_token' => $session->clientToken,
                'redirect_url' => $session->redirectUrl,
                'failure_reason' => null,
                'metadata' => $session->metadata !== [] ? $session->metadata : $attempt->metadata,
            ])->save();

            /** @var Order $lockedOrder */
            $lockedOrder = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();

            if ($lockedOrder->status === OrderStatus::PendingPayment) {
                $lockedOrder->forceFill([
                    'payment_provider' => $session->provider,
                    'payment_status' => PaymentAttemptStatus::AwaitingPayment->value,
                    'payment_reference' => $attempt->provider_order_id,
                    'provider_transaction_id' => $session->providerTransactionId ?? $lockedOrder->provider_transaction_id,
                    'payment_redirect_url' => $session->redirectUrl,
                ])->save();
            }

            return $attempt->fresh() ?? $attempt;
        });
    }

    public function getPaymentPageData(Order $order): array
    {
        $order->loadMissing(['items', 'latestPaymentAttempt']);
        $latestAttempt = $order->latestPaymentAttempt;
        $gateway = $this->resolveGatewayForOrder($order, $latestAttempt);
        $gatewayError = null;

        if (
            $order->isOnlinePayment()
            && $order->status === OrderStatus::PendingPayment
            && (! $order->payment_due_at instanceof CarbonInterface || $order->payment_due_at->isFuture())
            && (! $latestAttempt instanceof PaymentAttempt || ! $latestAttempt->hasUsableSession())
            && $gateway->isConfigured()
            && $order->payment_status !== PaymentAttemptStatus::Failed->value
        ) {
            try {
                $latestAttempt = $this->ensureActivePaymentAttempt($order);
                $order->refresh();
                $gateway = $this->resolveGatewayForOrder($order, $latestAttempt);
            } catch (PaymentGatewayException $exception) {
                $gatewayError = $exception->getMessage();
                $order->refresh();
                $latestAttempt = $order->latestPaymentAttempt()->first();
            }
        }

        $secondsRemaining = 0;

        if ($order->payment_due_at instanceof CarbonInterface && $order->status === OrderStatus::PendingPayment) {
            $secondsRemaining = max(0, (int) now()->diffInSeconds($order->payment_due_at, false));
        }

        $hasUsableSession = $latestAttempt instanceof PaymentAttempt && $latestAttempt->hasUsableSession();

        return [
            'order' => [
                'id' => $order->id,
                'orderNumber' => $order->order_number,
                'status' => $order->status->value,
                'statusLabel' => $order->status->label(),
                'paymentMethod' => $order->payment_method,
                'paymentChannel' => $order->payment_channel ?? ($order->payment_method === 'cod' ? 'Bayar di Tempat (COD)' : 'Pembayaran Online'),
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
                'provider' => $gateway->key(),
                'displayMode' => $gateway->displayMode()->value,
                'providerOrderId' => $latestAttempt instanceof PaymentAttempt
                    ? $latestAttempt->provider_order_id
                    : $order->payment_reference,
                'clientToken' => $hasUsableSession ? $latestAttempt->client_token : null,
                'redirectUrl' => $hasUsableSession ? $latestAttempt->redirect_url : null,
                'attemptStatus' => $latestAttempt?->status->value,
                'failureReason' => $gatewayError ?? $latestAttempt?->failure_reason,
                'canPay' => $order->isOnlinePayment()
                    && $order->status === OrderStatus::PendingPayment
                    && $hasUsableSession,
                'canRetry' => $order->isOnlinePayment()
                    && $order->status === OrderStatus::PendingPayment
                    && (! $order->payment_due_at instanceof CarbonInterface || $order->payment_due_at->isFuture())
                    && ! $hasUsableSession,
                'canSyncStatus' => $order->isOnlinePayment()
                    && $order->status === OrderStatus::PendingPayment
                    && ($latestAttempt instanceof PaymentAttempt || $order->payment_reference !== null),
                'selectedChannelCode' => PaymentChannel::fromLabel($order->payment_channel)?->value,
                'canSimulate' => ! app()->isProduction()
                    && $order->isOnlinePayment()
                    && $order->status === OrderStatus::PendingPayment
                    && $gateway->key() === 'mock'
                    && $hasUsableSession,
            ],
            'paymentGateway' => $gateway->frontendConfig(),
            'paymentChannels' => array_map(
                static fn (PaymentChannel $channel): array => $channel->toOptionArray(),
                $gateway->supportedChannels(),
            ),
        ];
    }

    public function syncPaymentStatusFromProvider(Order $order): Order
    {
        if (! $order->isOnlinePayment()) {
            return $order;
        }

        $attempt = $order->latestPaymentAttempt()->first();
        $providerOrderId = $attempt instanceof PaymentAttempt
            ? $attempt->provider_order_id
            : $order->payment_reference;

        if (! is_string($providerOrderId) || $providerOrderId === '') {
            return $order;
        }

        $gateway = $this->resolveGatewayForOrder($order, $attempt);
        $remoteEvent = $gateway->getPaymentStatus($providerOrderId);

        if (! $remoteEvent instanceof NormalizedPaymentEvent) {
            if ($attempt instanceof PaymentAttempt) {
                $attempt->forceFill(['last_synced_at' => now()])->save();
            }

            return $order->fresh() ?? $order;
        }

        $this->applyNormalizedPaymentEvent($order, $attempt, $remoteEvent, 'status_sync');

        return $order->fresh() ?? $order;
    }

    public function handleGatewayWebhook(
        string $provider,
        array $headers,
        string $rawBody,
        array $payload,
    ): array {
        $normalizedProvider = strtolower(trim($provider));

        if (! $this->gatewayManager->hasDriver($normalizedProvider)) {
            return [
                'http_status' => 404,
                'result' => 'unknown_provider',
                'message' => 'Unknown payment gateway provider.',
            ];
        }

        $gateway = $this->gatewayManager->driver($normalizedProvider);
        $verification = $gateway->parseAndVerifyWebhook($headers, $rawBody, $payload);

        if ($verification->isReplay) {
            $this->recordWebhookLog(
                provider: $gateway->key(),
                providerOrderId: $verification->providerOrderId,
                providerTransactionId: $verification->providerTransactionId,
                transactionStatus: $verification->transactionStatus,
                fraudStatus: $verification->fraudStatus,
                statusCode: $verification->statusCode,
                signatureValid: true,
                processingResult: 'replayed',
                sanitizedPayload: $verification->sanitizedPayload,
            );

            $message = 'Duplicate payment notification acknowledged.';

            return [
                'http_status' => 200,
                'result' => 'replayed',
                'message' => $message,
                'response_body' => $gateway->formatWebhookResponse(200, 'replayed', $message),
            ];
        }

        if (! $verification->signatureValid || ! $verification->event instanceof NormalizedPaymentEvent) {
            $httpStatus = $verification->httpStatusOverride ?? 403;
            $message = 'Invalid payment notification signature.';

            $this->recordWebhookLog(
                provider: $gateway->key(),
                providerOrderId: $verification->providerOrderId,
                providerTransactionId: $verification->providerTransactionId,
                transactionStatus: $verification->transactionStatus,
                fraudStatus: $verification->fraudStatus,
                statusCode: $verification->statusCode,
                signatureValid: false,
                processingResult: 'invalid_signature',
                sanitizedPayload: $verification->sanitizedPayload,
            );

            return [
                'http_status' => $httpStatus,
                'result' => 'invalid_signature',
                'message' => $message,
                'response_body' => $gateway->formatWebhookResponse($httpStatus, 'invalid_signature', $message),
            ];
        }

        $event = $verification->event;

        if ($event->isTestNotification) {
            $message = 'Payment gateway test notification acknowledged.';

            $this->recordWebhookLog(
                provider: $gateway->key(),
                providerOrderId: $event->providerOrderId,
                providerTransactionId: $event->providerTransactionId,
                transactionStatus: $event->providerStatus !== '' ? $event->providerStatus : null,
                fraudStatus: $event->fraudStatus,
                statusCode: $event->statusCode,
                signatureValid: true,
                processingResult: 'test_notification',
                sanitizedPayload: $event->sanitizedPayload,
            );

            return [
                'http_status' => 200,
                'result' => 'test_notification',
                'message' => $message,
                'response_body' => $gateway->formatWebhookResponse(200, 'test_notification', $message),
            ];
        }

        $attempt = PaymentAttempt::query()
            ->where('provider_order_id', $event->providerOrderId)
            ->first();

        $order = $attempt instanceof PaymentAttempt
            ? $attempt->order()->first()
            : Order::query()
                ->where('payment_reference', $event->providerOrderId)
                ->orWhere('order_number', $event->providerOrderId)
                ->first();

        if (! $order instanceof Order) {
            $message = 'Order not found for payment notification.';

            $this->recordWebhookLog(
                provider: $gateway->key(),
                providerOrderId: $event->providerOrderId !== '' ? $event->providerOrderId : null,
                providerTransactionId: $event->providerTransactionId,
                transactionStatus: $event->providerStatus !== '' ? $event->providerStatus : null,
                fraudStatus: $event->fraudStatus,
                statusCode: $event->statusCode,
                signatureValid: true,
                processingResult: 'order_not_found',
                sanitizedPayload: $event->sanitizedPayload,
            );

            return [
                'http_status' => 404,
                'result' => 'order_not_found',
                'message' => $message,
                'response_body' => $gateway->formatWebhookResponse(404, 'order_not_found', $message),
            ];
        }

        $processingResult = $this->applyNormalizedPaymentEvent($order, $attempt, $event, 'webhook');
        $message = 'Notification processed.';

        $this->recordWebhookLog(
            provider: $gateway->key(),
            providerOrderId: $event->providerOrderId,
            providerTransactionId: $event->providerTransactionId,
            transactionStatus: $event->providerStatus !== '' ? $event->providerStatus : null,
            fraudStatus: $event->fraudStatus,
            statusCode: $event->statusCode,
            signatureValid: true,
            processingResult: $processingResult,
            sanitizedPayload: $event->sanitizedPayload,
        );

        return [
            'http_status' => 200,
            'result' => $processingResult,
            'message' => $message,
            'response_body' => $gateway->formatWebhookResponse(200, $processingResult, $message),
        ];
    }

    public function simulateLocalPayment(Order $order, string $outcome): Order
    {
        if (app()->isProduction()) {
            throw new PaymentGatewayException(
                'Simulasi pembayaran tidak diizinkan pada lingkungan production.',
                403,
            );
        }

        if (! $order->isOnlinePayment() || $order->status !== OrderStatus::PendingPayment) {
            throw ValidationException::withMessages([
                'payment' => 'Pesanan ini tidak lagi menunggu pembayaran online.',
            ]);
        }

        $attempt = $order->latestPaymentAttempt()->first();
        $gateway = $this->resolveGatewayForOrder($order, $attempt);

        if (! $gateway instanceof MockPaymentGateway) {
            throw new PaymentGatewayException(
                'Simulasi pembayaran hanya tersedia ketika driver simulasi lokal aktif.',
                403,
            );
        }

        if (! $attempt instanceof PaymentAttempt) {
            $attempt = $this->ensureActivePaymentAttempt($order);
        }

        $signedPayload = $gateway->buildSignedSimulationPayload(
            $attempt->provider_order_id,
            $order->total_amount,
            $outcome,
        );

        $this->handleGatewayWebhook($gateway->key(), [], '', $signedPayload);

        return $order->fresh() ?? $order;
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

            $this->pricingEngine->restoreQuotaForOrder($lockedOrder);
            $this->voucherService->restoreForOrder($lockedOrder);

            $lockedOrder->forceFill([
                'stock_restored_at' => now(),
            ])->save();

            return true;
        });
    }

    public function cancelProviderTransactionIfPresent(Order $order): void
    {
        if (! $order->isOnlinePayment()) {
            return;
        }

        $latestAttempt = $order->latestPaymentAttempt()->first();
        $providerOrderId = $latestAttempt instanceof PaymentAttempt
            ? $latestAttempt->provider_order_id
            : $order->payment_reference;

        if (! is_string($providerOrderId) || $providerOrderId === '') {
            return;
        }

        $gateway = $this->resolveGatewayForOrder($order, $latestAttempt);

        if (! $gateway->isConfigured()) {
            return;
        }

        $gateway->cancelPayment($providerOrderId);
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
            if ($order->isOnlinePayment()) {
                $gateway = $this->resolveGatewayForOrder($order);

                if ($gateway->isConfigured()) {
                    try {
                        $order = $this->syncPaymentStatusFromProvider($order);
                    } catch (PaymentGatewayException $exception) {
                        Log::warning('Failed to sync overdue online order before auto-expire.', [
                            'order_id' => $order->id,
                            'order_number' => $order->order_number,
                            'provider' => $gateway->key(),
                            'reason' => $exception->getMessage(),
                        ]);
                    }
                }
            }

            $order->refresh();

            if ($order->status !== OrderStatus::PendingPayment) {
                continue;
            }

            if ($order->isOnlinePayment() && is_string($order->payment_reference) && $order->payment_reference !== '') {
                $gateway = $this->resolveGatewayForOrder($order);

                if ($gateway->isConfigured()) {
                    $gateway->expirePayment($order->payment_reference);
                }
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
                    'description' => 'Batas waktu pembayaran telah berakhir dan stok produk dikembalikan.',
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

    private function applyNormalizedPaymentEvent(
        Order $order,
        ?PaymentAttempt $attempt,
        NormalizedPaymentEvent $event,
        string $source,
    ): string {
        $alertNotification = null;

        $result = DB::transaction(function () use (
            $order,
            $attempt,
            $event,
            $source,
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
            $channelLabel = $event->paymentChannelLabel;
            $transactionId = $event->providerTransactionId;
            $sanitizedMeta = $event->sanitizedPayload;

            if ($event->status === NormalizedPaymentStatus::Paid) {
                $expectedAmount = $lockedOrder->total_amount;
                $paidAmount = $event->grossAmount ?? $expectedAmount;

                if ($paidAmount !== $expectedAmount) {
                    $reason = "Nominal pembayaran online (Rp{$paidAmount}) tidak sesuai total pesanan (Rp{$expectedAmount}).";

                    $lockedOrder->statusHistories()->create([
                        'status' => $lockedOrder->status->value,
                        'title' => 'Peringatan selisih nominal pembayaran',
                        'description' => $reason,
                        'location' => 'Payment Gateway',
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
                    $this->syncAttemptFields($lockedAttempt, PaymentAttemptStatus::Paid, $event, $now);

                    return 'ignored_duplicate';
                }

                if ($lockedOrder->status === OrderStatus::Cancelled) {
                    $this->syncAttemptFields($lockedAttempt, PaymentAttemptStatus::Paid, $event, $now);

                    $lockedOrder->forceFill([
                        'provider_transaction_id' => $transactionId ?? $lockedOrder->provider_transaction_id,
                    ])->save();

                    $lockedOrder->statusHistories()->create([
                        'status' => OrderStatus::Cancelled->value,
                        'title' => 'Pembayaran diterima setelah pesanan dibatalkan',
                        'description' => 'Dana masuk setelah status pesanan dibatalkan. Tim admin Kossuma Bogor telah diberi notifikasi untuk tindak lanjut.',
                        'location' => 'Payment Gateway',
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
                    'provider_transaction_id' => $transactionId ?? $lockedOrder->provider_transaction_id,
                    'paid_at' => $lockedOrder->paid_at ?? $now,
                ])->save();

                $this->syncAttemptFields($lockedAttempt, PaymentAttemptStatus::Paid, $event, $now);

                $lockedOrder->statusHistories()->create([
                    'status' => OrderStatus::Processing->value,
                    'title' => 'Pembayaran berhasil diverifikasi',
                    'description' => 'Pembayaran melalui '.($channelLabel ?? 'Pembayaran Online').' telah diterima ('.($source === 'webhook' ? 'notifikasi otomatis' : 'verifikasi status').'). Pesanan segera diproses.',
                    'location' => 'Payment Gateway',
                    'actor_type' => 'system',
                    'actor_id' => null,
                    'occurred_at' => $now,
                ]);

                return 'processed';
            }

            if ($event->status === NormalizedPaymentStatus::Challenge) {
                if ($this->isAlreadySettledOrAdvanced($lockedOrder)) {
                    return 'ignored_monotonic';
                }

                $lockedOrder->forceFill([
                    'payment_status' => 'challenge',
                    'payment_channel' => $channelLabel ?? $lockedOrder->payment_channel,
                    'provider_transaction_id' => $transactionId ?? $lockedOrder->provider_transaction_id,
                ])->save();

                $this->syncAttemptFields($lockedAttempt, PaymentAttemptStatus::AwaitingPayment, $event, $now);

                $lockedOrder->statusHistories()->create([
                    'status' => $lockedOrder->status->value,
                    'title' => 'Pembayaran dalam pemeriksaan keamanan',
                    'description' => 'Transaksi sedang ditinjau oleh sistem keamanan penyedia pembayaran.',
                    'location' => 'Payment Gateway',
                    'actor_type' => 'system',
                    'actor_id' => null,
                    'occurred_at' => $now,
                ]);

                return 'processed';
            }

            if ($event->status === NormalizedPaymentStatus::Pending) {
                if ($this->isAlreadySettledOrAdvanced($lockedOrder) || $lockedOrder->status === OrderStatus::Cancelled) {
                    return 'ignored_monotonic';
                }

                $lockedOrder->forceFill([
                    'payment_status' => 'pending',
                    'payment_channel' => $channelLabel ?? $lockedOrder->payment_channel,
                    'provider_transaction_id' => $transactionId ?? $lockedOrder->provider_transaction_id,
                ])->save();

                $this->syncAttemptFields($lockedAttempt, PaymentAttemptStatus::AwaitingPayment, $event, $now);

                return 'processed';
            }

            if (in_array($event->status, [
                NormalizedPaymentStatus::Expired,
                NormalizedPaymentStatus::Cancelled,
                NormalizedPaymentStatus::Failed,
            ], true)) {
                // Monotonic guard: NEVER downgrade a paid/processing/shipped/completed order.
                if ($this->isAlreadySettledOrAdvanced($lockedOrder)) {
                    return 'ignored_monotonic';
                }

                $attemptStatus = match ($event->status) {
                    NormalizedPaymentStatus::Expired => PaymentAttemptStatus::Expired,
                    NormalizedPaymentStatus::Cancelled => PaymentAttemptStatus::Cancelled,
                    default => PaymentAttemptStatus::Failed,
                };

                $this->syncAttemptFields($lockedAttempt, $attemptStatus, $event, $now);

                if (! $isLatestAttempt) {
                    return 'ignored_stale_attempt';
                }

                if ($lockedOrder->status === OrderStatus::Cancelled) {
                    $this->restoreOrderStockOnce($lockedOrder);

                    return 'ignored_duplicate';
                }

                $reason = match ($event->status) {
                    NormalizedPaymentStatus::Expired => 'Batas waktu pembayaran telah berakhir.',
                    NormalizedPaymentStatus::Cancelled => 'Transaksi pembayaran dibatalkan.',
                    default => 'Pembayaran ditolak atau gagal diproses oleh penyedia pembayaran.',
                };

                $lockedOrder->forceFill([
                    'status' => OrderStatus::Cancelled,
                    'payment_status' => $attemptStatus->value,
                    'payment_channel' => $channelLabel ?? $lockedOrder->payment_channel,
                    'provider_transaction_id' => $transactionId ?? $lockedOrder->provider_transaction_id,
                    'cancellation_reason' => $reason,
                    'cancelled_at' => $lockedOrder->cancelled_at ?? $now,
                ])->save();

                $this->restoreOrderStockOnce($lockedOrder);

                $lockedOrder->statusHistories()->create([
                    'status' => OrderStatus::Cancelled->value,
                    'title' => $event->status === NormalizedPaymentStatus::Expired
                        ? 'Pembayaran kedaluwarsa'
                        : 'Pembayaran dibatalkan atau gagal',
                    'description' => $reason.' Stok produk telah dikembalikan secara otomatis.',
                    'location' => 'Payment Gateway',
                    'actor_type' => 'system',
                    'actor_id' => null,
                    'occurred_at' => $now,
                ]);

                return 'processed';
            }

            if (in_array($event->status, [
                NormalizedPaymentStatus::Refunded,
                NormalizedPaymentStatus::PartialRefunded,
            ], true)) {
                $isPartial = $event->status === NormalizedPaymentStatus::PartialRefunded;

                $lockedOrder->forceFill([
                    'payment_status' => $isPartial ? 'partial_refund' : 'refund',
                    'provider_transaction_id' => $transactionId ?? $lockedOrder->provider_transaction_id,
                ])->save();

                $this->syncAttemptFields($lockedAttempt, PaymentAttemptStatus::Refunded, $event, $now);

                $lockedOrder->statusHistories()->create([
                    'status' => $lockedOrder->status->value,
                    'title' => $isPartial
                        ? 'Pengembalian dana sebagian dicatat'
                        : 'Pengembalian dana selesai diproses',
                    'description' => 'Status pengembalian dana diperbarui dari penyedia pembayaran.',
                    'location' => 'Payment Gateway',
                    'actor_type' => 'system',
                    'actor_id' => null,
                    'occurred_at' => $now,
                ]);

                return 'processed';
            }

            unset($sanitizedMeta);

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

    private function syncAttemptFields(
        ?PaymentAttempt $attempt,
        PaymentAttemptStatus $status,
        NormalizedPaymentEvent $event,
        CarbonInterface $now,
    ): void {
        if (! $attempt instanceof PaymentAttempt) {
            return;
        }

        $attempt->forceFill([
            'status' => $status,
            'provider_transaction_id' => $event->providerTransactionId ?? $attempt->provider_transaction_id,
            'payment_type' => $event->paymentType ?? $attempt->payment_type,
            'provider_status' => $event->providerStatus !== '' ? $event->providerStatus : $attempt->provider_status,
            'fraud_status' => $event->fraudStatus ?? $attempt->fraud_status,
            'last_synced_at' => $now,
            'metadata' => $event->sanitizedPayload !== [] ? $event->sanitizedPayload : $attempt->metadata,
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

    private function resolveGatewayForOrder(Order $order, ?PaymentAttempt $attempt = null): PaymentGatewayInterface
    {
        $providerName = $attempt instanceof PaymentAttempt && trim($attempt->provider) !== ''
            ? $attempt->provider
            : $order->payment_provider;

        return $this->gatewayManager->driver(
            is_string($providerName) && trim($providerName) !== '' ? $providerName : null,
        );
    }

    private function buildCheckoutPayload(
        Order $order,
        PaymentAttempt $attempt,
        CarbonInterface $expiryAt,
        ?PaymentChannel $selectedChannel = null,
    ): PaymentCheckoutPayload {
        $order->loadMissing(['user', 'items']);

        $items = [];

        foreach ($order->items as $item) {
            $items[] = [
                'id' => 'PROD-'.($item->product_id ?? $item->id),
                'name' => $item->product_name,
                'price' => $item->price,
                'quantity' => $item->quantity,
            ];
        }

        if ($order->shipping_fee > 0) {
            $items[] = [
                'id' => 'SHIPPING',
                'name' => 'Ongkos Kirim ('.($order->shipping_courier ?? 'Kurir').')',
                'price' => $order->shipping_fee,
                'quantity' => 1,
            ];
        }

        if ($order->service_fee > 0) {
            $items[] = [
                'id' => 'SERVICE-FEE',
                'name' => 'Biaya Layanan',
                'price' => $order->service_fee,
                'quantity' => 1,
            ];
        }

        if ($order->discount_amount > 0) {
            $items[] = [
                'id' => 'VOUCHER-DISCOUNT',
                'name' => 'Potongan Voucher',
                'price' => -$order->discount_amount,
                'quantity' => 1,
            ];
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

        return new PaymentCheckoutPayload(
            orderId: $order->id,
            orderNumber: $order->order_number,
            providerOrderId: $attempt->provider_order_id,
            grossAmount: $order->total_amount,
            items: $items,
            customerName: $recipientName,
            customerEmail: $fallbackEmail,
            customerPhone: $phone,
            shippingAddress: [
                'recipientName' => $recipientName,
                'phone' => $phone,
                'fullAddress' => (string) ($address['fullAddress'] ?? 'Kota Bogor'),
                'city' => (string) ($address['city'] ?? 'Kota Bogor'),
                'postalCode' => (string) ($address['postalCode'] ?? ''),
            ],
            expiryAt: $expiryAt,
            finishUrl: route('checkout.payment.show', ['order' => $order->id, 'from' => 'gateway']),
            selectedChannel: $selectedChannel,
        );
    }

    private function ensureOrderPaymentPreparedIfNeeded(Order $order): Order
    {
        if (! $order->isOnlinePayment() || $order->status !== OrderStatus::PendingPayment) {
            return $order->fresh() ?? $order;
        }

        $latestAttempt = $order->latestPaymentAttempt()->first();
        $gateway = $this->resolveGatewayForOrder($order, $latestAttempt);

        if (! $gateway->isConfigured()) {
            return $order->fresh() ?? $order;
        }

        if ($latestAttempt instanceof PaymentAttempt && $latestAttempt->hasUsableSession()) {
            return $order->fresh() ?? $order;
        }

        try {
            $this->ensureActivePaymentAttempt($order);
        } catch (PaymentGatewayException) {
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
     * @return array{address: UserAddress|null, snapshot: array<string, float|string>}
     */
    private function resolveAddressAndSnapshot(User $user, string $shippingMethod, ?int $addressId): array
    {
        if ($addressId !== null) {
            $address = $user->addresses()->whereKey($addressId)->first();

            if (! $address instanceof UserAddress) {
                throw ValidationException::withMessages([
                    'user_address_id' => 'Alamat pengiriman tidak ditemukan pada akun Anda.',
                ]);
            }

            return [
                'address' => $address,
                'snapshot' => [
                    'label' => $address->label,
                    'recipientName' => $address->recipient_name,
                    'phone' => $address->phone,
                    'fullAddress' => $address->full_address,
                    'district' => $address->district_name,
                    'city' => $address->city_name,
                    'provinceName' => $address->province_name,
                    'postalCode' => $address->postal_code,
                    'courierNote' => $address->courier_notes ?? '',
                    'latitude' => (float) $address->latitude,
                    'longitude' => (float) $address->longitude,
                ],
            ];
        }

        if ($shippingMethod === ShippingService::PICKUP_METHOD_ID) {
            $office = $this->officeSettingService->get();

            return [
                'address' => null,
                'snapshot' => [
                    'label' => $office->name,
                    'recipientName' => $user->name,
                    'phone' => $user->phone ?? $office->phone,
                    'fullAddress' => $office->full_address,
                    'district' => $office->district_name,
                    'city' => $office->city_name,
                    'provinceName' => $office->province_name,
                    'postalCode' => $office->postal_code,
                    'courierNote' => "Pengambilan langsung di {$office->name}",
                    'latitude' => (float) $office->latitude,
                    'longitude' => (float) $office->longitude,
                ],
            ];
        }

        throw ValidationException::withMessages([
            'user_address_id' => 'Pilih alamat pengiriman terlebih dahulu sebelum melanjutkan pembayaran.',
        ]);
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
        return max(15, (int) config('payment.expiry_minutes', 1440));
    }

    /**
     * @param  array<string, mixed>  $sanitizedPayload
     */
    private function recordWebhookLog(
        string $provider,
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
            'provider' => $provider,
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
