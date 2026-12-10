<?php

namespace App\Services\ReturnOrder;

use App\Contracts\Notification\NotificationServiceInterface;
use App\Contracts\ReturnOrder\ReturnOrderServiceInterface;
use App\Enums\Order\OrderStatus;
use App\Enums\ReturnOrder\ReturnReasonCategory;
use App\Enums\ReturnOrder\ReturnResolutionType;
use App\Enums\ReturnOrder\ReturnStatus;
use App\Models\Order\Order;
use App\Models\Order\OrderItem;
use App\Models\Product\Product;
use App\Models\ReturnOrder\ReturnRequest;
use App\Models\ReturnOrder\ReturnRequestItem;
use App\Models\User;
use App\Notifications\ReturnOrder\ReturnRequestSubmittedNotification;
use App\Notifications\ReturnOrder\ReturnRequestUpdatedNotification;
use App\Services\Product\ProductImageOptimizationService;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ReturnOrderService implements ReturnOrderServiceInterface
{
    private const int PER_PAGE = 15;

    public function __construct(
        public readonly ProductImageOptimizationService $imageOptimizationService,
        public readonly NotificationServiceInterface $notificationService,
    ) {}

    public function canOrderRequestReturn(Order $order): bool
    {
        if (! in_array($order->status, [OrderStatus::Shipped, OrderStatus::Completed], true)) {
            return false;
        }

        if ($order->status === OrderStatus::Completed) {
            $windowDays = max(1, (int) config('order.return_window_days', 7));
            $referenceTime = $order->completed_at ?? $order->updated_at;

            if ($referenceTime !== null && $referenceTime->lt(now()->subDays($windowDays))) {
                return false;
            }
        }

        if ($order->relationLoaded('returnRequests')) {
            return ! $order->returnRequests->contains(
                static fn (ReturnRequest $req): bool => $req->status !== ReturnStatus::Rejected,
            );
        }

        return ! ReturnRequest::query()
            ->where('order_id', $order->id)
            ->where('status', '!=', ReturnStatus::Rejected->value)
            ->exists();
    }

    public function submitCustomerReturn(
        User $user,
        Order $order,
        array $data,
        array $evidenceFiles,
    ): ReturnRequest {
        if ($evidenceFiles === []) {
            throw ValidationException::withMessages([
                'evidence_files' => 'Mohon unggah minimal 1 bukti foto atau video kondisi barang.',
            ]);
        }

        $reasonCategory = ReturnReasonCategory::tryFrom($data['reason_category']);
        $resolutionType = ReturnResolutionType::tryFrom($data['resolution_type']);

        if (! $reasonCategory instanceof ReturnReasonCategory) {
            throw ValidationException::withMessages([
                'reason_category' => 'Kategori alasan retur tidak valid.',
            ]);
        }

        if (! $resolutionType instanceof ReturnResolutionType) {
            throw ValidationException::withMessages([
                'resolution_type' => 'Solusi pengembalian tidak valid.',
            ]);
        }

        $storedEvidence = $this->storeEvidenceFiles($evidenceFiles);

        if ($storedEvidence === []) {
            throw ValidationException::withMessages([
                'evidence_files' => 'Gagal menyimpan file bukti. Mohon unggah ulang foto atau video Anda.',
            ]);
        }

        $returnRequest = DB::transaction(function () use (
            $user,
            $order,
            $data,
            $reasonCategory,
            $resolutionType,
            $storedEvidence,
        ): ReturnRequest {
            /** @var Order $lockedOrder */
            $lockedOrder = Order::query()
                ->whereKey($order->id)
                ->with(['items'])
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedOrder->user_id !== $user->id) {
                throw ValidationException::withMessages([
                    'order' => 'Anda tidak memiliki akses ke pesanan ini.',
                ]);
            }

            if (! in_array($lockedOrder->status, [OrderStatus::Shipped, OrderStatus::Completed], true)) {
                throw ValidationException::withMessages([
                    'order' => 'Pengajuan retur hanya dapat dilakukan untuk pesanan yang sudah dikirim atau selesai.',
                ]);
            }

            if ($lockedOrder->status === OrderStatus::Completed) {
                $windowDays = max(1, (int) config('order.return_window_days', 7));
                $referenceTime = $lockedOrder->completed_at ?? $lockedOrder->updated_at;

                if ($referenceTime !== null && $referenceTime->lt(now()->subDays($windowDays))) {
                    throw ValidationException::withMessages([
                        'order' => "Masa garansi pengajuan retur ({$windowDays} hari setelah pesanan selesai) telah berakhir.",
                    ]);
                }
            }

            $hasActiveReturn = ReturnRequest::query()
                ->where('order_id', $lockedOrder->id)
                ->where('status', '!=', ReturnStatus::Rejected->value)
                ->lockForUpdate()
                ->exists();

            if ($hasActiveReturn) {
                throw ValidationException::withMessages([
                    'order' => 'Pesanan ini sudah memiliki pengajuan retur yang sedang diproses atau selesai.',
                ]);
            }

            $orderItemsById = $lockedOrder->items->keyBy('id');
            $seenItemIds = [];
            $preparedItems = [];
            $calculatedRefund = 0;

            foreach ($data['items'] as $row) {
                $itemId = (int) $row['order_item_id'];
                $qty = (int) $row['quantity'];

                if (in_array($itemId, $seenItemIds, true)) {
                    throw ValidationException::withMessages([
                        'items' => 'Item produk retur tidak boleh dipilih ganda.',
                    ]);
                }

                $orderItem = $orderItemsById->get($itemId);

                if (! $orderItem instanceof OrderItem) {
                    throw ValidationException::withMessages([
                        'items' => 'Produk yang dipilih tidak termasuk dalam pesanan ini.',
                    ]);
                }

                if ($qty < 1 || $qty > $orderItem->quantity) {
                    throw ValidationException::withMessages([
                        'items' => "Jumlah retur untuk {$orderItem->product_name} harus antara 1 hingga {$orderItem->quantity}.",
                    ]);
                }

                $seenItemIds[] = $itemId;
                $lineSubtotal = $orderItem->price * $qty;
                $calculatedRefund += $lineSubtotal;

                $preparedItems[] = [
                    'order_item_id' => $orderItem->id,
                    'product_id' => $orderItem->product_id,
                    'product_name' => $orderItem->product_name,
                    'unit_price' => $orderItem->price,
                    'quantity' => $qty,
                    'subtotal' => $lineSubtotal,
                ];
            }

            if ($preparedItems === []) {
                throw ValidationException::withMessages([
                    'items' => 'Pilih minimal 1 produk yang ingin diajukan retur.',
                ]);
            }

            $refundAmount = $resolutionType === ReturnResolutionType::Refund
                ? min($lockedOrder->total_amount, $calculatedRefund)
                : 0;

            $returnNumber = $this->generateUniqueReturnNumber();

            /** @var ReturnRequest $created */
            $created = ReturnRequest::query()->create([
                'return_number' => $returnNumber,
                'order_id' => $lockedOrder->id,
                'user_id' => $user->id,
                'reason_category' => $reasonCategory,
                'resolution_type' => $resolutionType,
                'status' => ReturnStatus::Requested,
                'customer_description' => trim($data['customer_description']),
                'evidence_files' => $storedEvidence,
                'refund_amount' => $refundAmount,
                'requires_return_shipment' => true,
            ]);

            foreach ($preparedItems as $itemPayload) {
                $created->items()->create($itemPayload);
            }

            $lockedOrder->statusHistories()->create([
                'status' => $lockedOrder->status->value,
                'title' => "Pengajuan retur {$returnNumber} dikirim oleh pembeli",
                'description' => "{$resolutionType->label()} • Alasan: {$reasonCategory->label()}.",
                'location' => 'Portal Pelanggan Kossuma',
                'actor_type' => 'customer',
                'actor_id' => $user->id,
                'occurred_at' => now(),
            ]);

            return $created->load(['order', 'items', 'user']);
        });

        $this->notificationService->notifyRole(
            'Admin',
            new ReturnRequestSubmittedNotification($returnRequest, 'submitted'),
        );

        return $returnRequest;
    }

    public function submitReturnShipment(
        User $user,
        ReturnRequest $returnRequest,
        string $courierName,
        string $trackingNumber,
    ): ReturnRequest {
        $updated = DB::transaction(function () use ($user, $returnRequest, $courierName, $trackingNumber): ReturnRequest {
            /** @var ReturnRequest $locked */
            $locked = ReturnRequest::query()
                ->whereKey($returnRequest->id)
                ->with(['order'])
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->user_id !== $user->id) {
                throw ValidationException::withMessages([
                    'return_request' => 'Anda tidak memiliki akses ke pengajuan retur ini.',
                ]);
            }

            if ($locked->status !== ReturnStatus::Approved || ! $locked->requires_return_shipment) {
                throw ValidationException::withMessages([
                    'return_tracking_number' => 'Nomor resi pengembalian hanya dapat diisi saat retur disetujui dan memerlukan pengiriman balik.',
                ]);
            }

            $cleanCourier = trim($courierName);
            $cleanTracking = trim($trackingNumber);

            $locked->forceFill([
                'status' => ReturnStatus::ShippedBack,
                'return_courier_name' => $cleanCourier,
                'return_tracking_number' => $cleanTracking,
                'shipped_back_at' => now(),
            ])->save();

            $locked->order->statusHistories()->create([
                'status' => $locked->order->status->value,
                'title' => "Barang retur {$locked->return_number} dikirim balik oleh pembeli",
                'description' => "Ekspedisi: {$cleanCourier} • Nomor resi: {$cleanTracking}.",
                'location' => 'Portal Pelanggan Kossuma',
                'actor_type' => 'customer',
                'actor_id' => $user->id,
                'occurred_at' => now(),
            ]);

            return $locked->fresh(['order', 'items', 'user']) ?? $locked;
        });

        $this->notificationService->notifyRole(
            'Admin',
            new ReturnRequestSubmittedNotification($updated, 'shipped_back'),
        );

        return $updated;
    }

    public function approveReturn(
        User $admin,
        ReturnRequest $returnRequest,
        bool $requiresReturnShipment,
        ?int $refundAmount = null,
        ?string $notes = null,
    ): ReturnRequest {
        $updated = DB::transaction(function () use ($admin, $returnRequest, $requiresReturnShipment, $refundAmount, $notes): ReturnRequest {
            /** @var ReturnRequest $locked */
            $locked = ReturnRequest::query()
                ->whereKey($returnRequest->id)
                ->with(['order', 'user'])
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->status !== ReturnStatus::Requested) {
                throw ValidationException::withMessages([
                    'return_request' => 'Hanya pengajuan retur berstatus Menunggu Tinjauan yang dapat disetujui.',
                ]);
            }

            $finalRefund = $locked->refund_amount;

            if ($locked->resolution_type === ReturnResolutionType::Refund && $refundAmount !== null) {
                if ($refundAmount < 0 || $refundAmount > $locked->order->total_amount) {
                    throw ValidationException::withMessages([
                        'refund_amount' => 'Nominal pengembalian dana tidak boleh melebihi total tagihan pesanan.',
                    ]);
                }

                $finalRefund = $refundAmount;
            }

            $cleanNotes = is_string($notes) && trim($notes) !== '' ? trim($notes) : null;

            $locked->forceFill([
                'status' => ReturnStatus::Approved,
                'requires_return_shipment' => $requiresReturnShipment,
                'refund_amount' => $finalRefund,
                'admin_decision_notes' => $cleanNotes,
                'resolved_by' => $admin->id,
                'approved_at' => now(),
            ])->save();

            $locked->order->statusHistories()->create([
                'status' => $locked->order->status->value,
                'title' => "Pengajuan retur {$locked->return_number} disetujui Head Office",
                'description' => $cleanNotes ?? ($requiresReturnShipment
                    ? 'Silakan kirim balik barang sesuai instruksi tim Kossuma Bogor.'
                    : 'Disetujui tanpa perlu pengiriman balik barang.'),
                'location' => 'Head Office Kossuma Bogor',
                'actor_type' => 'admin',
                'actor_id' => $admin->id,
                'occurred_at' => now(),
            ]);

            return $locked->fresh(['order', 'items', 'user', 'resolver']) ?? $locked;
        });

        $this->notificationService->notifyUser(
            $updated->user,
            new ReturnRequestUpdatedNotification($updated),
        );

        return $updated;
    }

    public function rejectReturn(
        User $admin,
        ReturnRequest $returnRequest,
        string $notes,
    ): ReturnRequest {
        $updated = DB::transaction(function () use ($admin, $returnRequest, $notes): ReturnRequest {
            /** @var ReturnRequest $locked */
            $locked = ReturnRequest::query()
                ->whereKey($returnRequest->id)
                ->with(['order', 'user'])
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->status !== ReturnStatus::Requested) {
                throw ValidationException::withMessages([
                    'return_request' => 'Hanya pengajuan retur berstatus Menunggu Tinjauan yang dapat ditolak.',
                ]);
            }

            $cleanNotes = trim($notes);

            $locked->forceFill([
                'status' => ReturnStatus::Rejected,
                'admin_decision_notes' => $cleanNotes,
                'resolved_by' => $admin->id,
                'resolved_at' => now(),
            ])->save();

            $locked->order->statusHistories()->create([
                'status' => $locked->order->status->value,
                'title' => "Pengajuan retur {$locked->return_number} ditolak Head Office",
                'description' => 'Catatan: '.$cleanNotes,
                'location' => 'Head Office Kossuma Bogor',
                'actor_type' => 'admin',
                'actor_id' => $admin->id,
                'occurred_at' => now(),
            ]);

            return $locked->fresh(['order', 'items', 'user', 'resolver']) ?? $locked;
        });

        $this->notificationService->notifyUser(
            $updated->user,
            new ReturnRequestUpdatedNotification($updated),
        );

        return $updated;
    }

    public function resolveReturn(
        User $admin,
        ReturnRequest $returnRequest,
        array $data,
    ): ReturnRequest {
        $updated = DB::transaction(function () use ($admin, $returnRequest, $data): ReturnRequest {
            /** @var ReturnRequest $locked */
            $locked = ReturnRequest::query()
                ->whereKey($returnRequest->id)
                ->with(['order', 'user'])
                ->lockForUpdate()
                ->firstOrFail();

            $canResolveFromApproved = $locked->status === ReturnStatus::Approved && ! $locked->requires_return_shipment;
            $canResolveFromShippedBack = $locked->status === ReturnStatus::ShippedBack;

            if (! $canResolveFromApproved && ! $canResolveFromShippedBack) {
                throw ValidationException::withMessages([
                    'return_request' => 'Retur belum siap diselesaikan. Pastikan pengajuan sudah disetujui dan barang telah dikirim balik (bila diperlukan).',
                ]);
            }

            $now = now();
            $cleanNotes = is_string($data['notes'] ?? null) && trim($data['notes']) !== ''
                ? trim($data['notes'])
                : $locked->admin_decision_notes;

            if ($locked->resolution_type === ReturnResolutionType::Refund) {
                $finalRefund = isset($data['refund_amount'])
                    ? (int) $data['refund_amount']
                    : $locked->refund_amount;

                if ($finalRefund < 1 || $finalRefund > $locked->order->total_amount) {
                    throw ValidationException::withMessages([
                        'refund_amount' => 'Nominal pengembalian dana harus antara Rp1 hingga total tagihan pesanan.',
                    ]);
                }

                $locked->forceFill([
                    'status' => ReturnStatus::Refunded,
                    'refund_amount' => $finalRefund,
                    'admin_decision_notes' => $cleanNotes,
                    'resolved_by' => $admin->id,
                    'resolved_at' => $now,
                ])->save();

                $locked->order->forceFill([
                    'payment_status' => 'refunded',
                ])->save();

                $locked->order->statusHistories()->create([
                    'status' => $locked->order->status->value,
                    'title' => "Pengembalian dana retur {$locked->return_number} selesai",
                    'description' => 'Dana sebesar Rp'.number_format($finalRefund, 0, ',', '.').' telah dikembalikan kepada pembeli.',
                    'location' => 'Head Office Kossuma Bogor',
                    'actor_type' => 'admin',
                    'actor_id' => $admin->id,
                    'occurred_at' => $now,
                ]);
            } else {
                $exchangeCourier = trim((string) ($data['exchange_courier_name'] ?? ''));
                $exchangeTracking = trim((string) ($data['exchange_tracking_number'] ?? ''));

                if ($exchangeCourier === '' || $exchangeTracking === '') {
                    throw ValidationException::withMessages([
                        'exchange_courier_name' => 'Nama ekspedisi dan nomor resi pengiriman barang pengganti wajib diisi.',
                    ]);
                }

                $locked->forceFill([
                    'status' => ReturnStatus::Exchanged,
                    'exchange_courier_name' => $exchangeCourier,
                    'exchange_tracking_number' => $exchangeTracking,
                    'admin_decision_notes' => $cleanNotes,
                    'resolved_by' => $admin->id,
                    'resolved_at' => $now,
                ])->save();

                $locked->order->statusHistories()->create([
                    'status' => $locked->order->status->value,
                    'title' => "Barang pengganti retur {$locked->return_number} telah dikirim",
                    'description' => "Ekspedisi: {$exchangeCourier} • Nomor resi: {$exchangeTracking}.",
                    'location' => 'Head Office Kossuma Bogor',
                    'actor_type' => 'admin',
                    'actor_id' => $admin->id,
                    'occurred_at' => $now,
                ]);
            }

            return $locked->fresh(['order', 'items', 'user', 'resolver']) ?? $locked;
        });

        $this->notificationService->notifyUser(
            $updated->user,
            new ReturnRequestUpdatedNotification($updated),
        );

        return $updated;
    }

    public function closeReturn(
        User $admin,
        ReturnRequest $returnRequest,
        ?string $notes = null,
    ): ReturnRequest {
        $updated = DB::transaction(function () use ($admin, $returnRequest, $notes): ReturnRequest {
            /** @var ReturnRequest $locked */
            $locked = ReturnRequest::query()
                ->whereKey($returnRequest->id)
                ->with(['order', 'user'])
                ->lockForUpdate()
                ->firstOrFail();

            if (! in_array($locked->status, [ReturnStatus::Refunded, ReturnStatus::Exchanged], true)) {
                throw ValidationException::withMessages([
                    'return_request' => 'Hanya retur yang sudah selesai diproses (dana dikembalikan atau barang pengganti dikirim) yang dapat ditutup.',
                ]);
            }

            $cleanNotes = is_string($notes) && trim($notes) !== ''
                ? trim($notes)
                : $locked->admin_decision_notes;

            $locked->forceFill([
                'status' => ReturnStatus::Closed,
                'admin_decision_notes' => $cleanNotes,
                'resolved_by' => $admin->id,
                'resolved_at' => $locked->resolved_at ?? now(),
            ])->save();

            return $locked->fresh(['order', 'items', 'user', 'resolver']) ?? $locked;
        });

        $this->notificationService->notifyUser(
            $updated->user,
            new ReturnRequestUpdatedNotification($updated),
        );

        return $updated;
    }

    public function getCustomerReturnsPageData(User $user): array
    {
        $returns = ReturnRequest::query()
            ->where('user_id', $user->id)
            ->with([
                'order:id,order_number,total_amount,status',
                'items.orderItem:id,product_image_path,unit_label',
                'items.product:id,slug',
                'items.product.primaryImage',
            ])
            ->latest('id')
            ->get();

        return [
            'returns' => $returns->map(fn (ReturnRequest $req): array => $this->formatCustomerReturn($req))->values()->all(),
        ];
    }

    public function getAdminReturnsPageData(array $filters = []): array
    {
        $search = is_string($filters['search'] ?? null) ? trim($filters['search']) : '';
        $status = is_string($filters['status'] ?? null) ? trim($filters['status']) : 'all';
        $resolutionType = is_string($filters['resolution_type'] ?? null) ? trim($filters['resolution_type']) : '';

        $query = ReturnRequest::query()
            ->with([
                'order:id,order_number,total_amount,status',
                'user:id,name,email,phone',
                'items',
            ]);

        if ($search !== '') {
            $like = '%'.addcslashes($search, '%_\\').'%';
            $query->where(function (Builder $searchQuery) use ($like): void {
                $searchQuery
                    ->where('return_number', 'like', $like)
                    ->orWhereHas('order', fn (Builder $orderQ) => $orderQ->where('order_number', 'like', $like))
                    ->orWhereHas('user', fn (Builder $userQ) => $userQ->where('name', 'like', $like)->orWhere('email', 'like', $like));
            });
        }

        if ($status !== '' && $status !== 'all' && in_array($status, ReturnStatus::values(), true)) {
            $query->where('status', $status);
        }

        if ($resolutionType !== '' && in_array($resolutionType, ReturnResolutionType::values(), true)) {
            $query->where('resolution_type', $resolutionType);
        }

        $paginator = $query->latest('id')->paginate(self::PER_PAGE)->withQueryString();
        $paginator->setCollection(
            $paginator->getCollection()->map(fn (ReturnRequest $req): array => $this->formatAdminReturnRow($req)),
        );

        $statusRows = ReturnRequest::query()
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $statusCounts = ['all' => 0];
        foreach (ReturnStatus::values() as $statusKey) {
            $count = (int) ($statusRows[$statusKey] ?? 0);
            $statusCounts[$statusKey] = $count;
            $statusCounts['all'] += $count;
        }

        return [
            'returns' => $paginator,
            'statusCounts' => $statusCounts,
            'stats' => [
                'total' => $statusCounts['all'],
                'requested' => $statusCounts[ReturnStatus::Requested->value],
                'in_progress' => $statusCounts[ReturnStatus::Approved->value] + $statusCounts[ReturnStatus::ShippedBack->value],
                'resolved' => $statusCounts[ReturnStatus::Refunded->value] + $statusCounts[ReturnStatus::Exchanged->value] + $statusCounts[ReturnStatus::Closed->value],
                'rejected' => $statusCounts[ReturnStatus::Rejected->value],
            ],
            'filters' => [
                'search' => $search,
                'status' => $status !== '' ? $status : 'all',
                'resolution_type' => $resolutionType,
            ],
        ];
    }

    public function getAdminReturnDetail(ReturnRequest $returnRequest): array
    {
        $returnRequest->load([
            'order.items',
            'user:id,name,email,phone',
            'resolver:id,name',
            'items.orderItem:id,product_image_path,unit_label,quantity',
            'items.product:id,slug',
            'items.product.primaryImage',
        ]);

        $order = $returnRequest->order;
        $user = $returnRequest->user;
        $canResolve = $returnRequest->status === ReturnStatus::ShippedBack
            || ($returnRequest->status === ReturnStatus::Approved && ! $returnRequest->requires_return_shipment);

        return [
            'id' => $returnRequest->id,
            'returnNumber' => $returnRequest->return_number,
            'status' => $returnRequest->status->value,
            'statusLabel' => $returnRequest->status->label(),
            'reasonCategory' => $returnRequest->reason_category->value,
            'reasonLabel' => $returnRequest->reason_category->label(),
            'resolutionType' => $returnRequest->resolution_type->value,
            'resolutionLabel' => $returnRequest->resolution_type->label(),
            'customerDescription' => $returnRequest->customer_description,
            'evidenceFiles' => $returnRequest->resolvedEvidenceFiles(),
            'adminDecisionNotes' => $returnRequest->admin_decision_notes,
            'resolverName' => $returnRequest->resolver instanceof User ? $returnRequest->resolver->name : null,
            'refundAmount' => $returnRequest->refund_amount,
            'requiresReturnShipment' => $returnRequest->requires_return_shipment,
            'returnCourierName' => $returnRequest->return_courier_name,
            'returnTrackingNumber' => $returnRequest->return_tracking_number,
            'exchangeCourierName' => $returnRequest->exchange_courier_name,
            'exchangeTrackingNumber' => $returnRequest->exchange_tracking_number,
            'createdAtLabel' => $this->formatIndonesianDate($returnRequest->created_at),
            'approvedAtLabel' => $this->formatIndonesianDate($returnRequest->approved_at),
            'shippedBackAtLabel' => $this->formatIndonesianDate($returnRequest->shipped_back_at),
            'resolvedAtLabel' => $this->formatIndonesianDate($returnRequest->resolved_at),
            'order' => [
                'id' => $order->id,
                'orderNumber' => $order->order_number,
                'status' => $order->status->value,
                'statusLabel' => $order->status->label(),
                'paymentStatus' => $order->payment_status,
                'totalAmount' => $order->total_amount,
            ],
            'customer' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'phone' => (string) ($user->phone ?? ''),
            ],
            'items' => $returnRequest->items->map(function (ReturnRequestItem $item): array {
                $orderItem = $item->orderItem;
                $product = $item->product;
                $imageUrl = $orderItem->product_image_path !== null
                    ? Product::resolveImageUrl($orderItem->product_image_path, true)
                    : $product?->getPrimaryImageUrl(true);

                return [
                    'id' => $item->id,
                    'orderItemId' => $item->order_item_id,
                    'productName' => $item->product_name,
                    'unitLabel' => $orderItem->unit_label ?? '',
                    'imageUrl' => $imageUrl,
                    'unitPrice' => $item->unit_price,
                    'quantity' => $item->quantity,
                    'orderedQuantity' => $orderItem->quantity,
                    'subtotal' => $item->subtotal,
                ];
            })->values()->all(),
            'actions' => [
                'canApprove' => $returnRequest->status === ReturnStatus::Requested,
                'canReject' => $returnRequest->status === ReturnStatus::Requested,
                'canResolve' => $canResolve,
                'canClose' => in_array($returnRequest->status, [ReturnStatus::Refunded, ReturnStatus::Exchanged], true),
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function formatCustomerReturn(ReturnRequest $returnRequest): array
    {
        return [
            'id' => $returnRequest->id,
            'returnNumber' => $returnRequest->return_number,
            'orderId' => $returnRequest->order_id,
            'orderNumber' => $returnRequest->order->order_number,
            'status' => $returnRequest->status->value,
            'statusLabel' => $returnRequest->status->label(),
            'reasonCategory' => $returnRequest->reason_category->value,
            'reasonLabel' => $returnRequest->reason_category->label(),
            'resolutionType' => $returnRequest->resolution_type->value,
            'resolutionLabel' => $returnRequest->resolution_type->label(),
            'customerDescription' => $returnRequest->customer_description,
            'evidenceFiles' => $returnRequest->resolvedEvidenceFiles(),
            'adminDecisionNotes' => $returnRequest->admin_decision_notes,
            'refundAmount' => $returnRequest->refund_amount,
            'requiresReturnShipment' => $returnRequest->requires_return_shipment,
            'returnCourierName' => $returnRequest->return_courier_name,
            'returnTrackingNumber' => $returnRequest->return_tracking_number,
            'exchangeCourierName' => $returnRequest->exchange_courier_name,
            'exchangeTrackingNumber' => $returnRequest->exchange_tracking_number,
            'createdAtLabel' => $this->formatIndonesianDate($returnRequest->created_at),
            'resolvedAtLabel' => $this->formatIndonesianDate($returnRequest->resolved_at),
            'canSubmitShipment' => $returnRequest->status === ReturnStatus::Approved && $returnRequest->requires_return_shipment,
            'items' => $returnRequest->items->map(function (ReturnRequestItem $item): array {
                $orderItem = $item->orderItem;
                $product = $item->product;
                $imageUrl = $orderItem->product_image_path !== null
                    ? Product::resolveImageUrl($orderItem->product_image_path, true)
                    : $product?->getPrimaryImageUrl(true);

                return [
                    'id' => $item->id,
                    'productName' => $item->product_name,
                    'unitLabel' => $orderItem->unit_label ?? '',
                    'imageUrl' => $imageUrl,
                    'unitPrice' => $item->unit_price,
                    'quantity' => $item->quantity,
                    'subtotal' => $item->subtotal,
                ];
            })->values()->all(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function formatAdminReturnRow(ReturnRequest $returnRequest): array
    {
        $firstItem = $returnRequest->items->first();

        return [
            'id' => $returnRequest->id,
            'return_number' => $returnRequest->return_number,
            'order_id' => $returnRequest->order_id,
            'order_number' => $returnRequest->order->order_number,
            'customer_name' => $returnRequest->user->name,
            'customer_email' => $returnRequest->user->email,
            'reason_label' => $returnRequest->reason_category->label(),
            'resolution_type' => $returnRequest->resolution_type->value,
            'resolution_label' => $returnRequest->resolution_type->label(),
            'status' => $returnRequest->status->value,
            'status_label' => $returnRequest->status->label(),
            'refund_amount' => $returnRequest->refund_amount,
            'primary_item_name' => $firstItem instanceof ReturnRequestItem ? $firstItem->product_name : '-',
            'other_items_count' => max(0, $returnRequest->items->count() - 1),
            'created_at_label' => $this->formatIndonesianDate($returnRequest->created_at),
        ];
    }

    /**
     * @param  list<UploadedFile>  $evidenceFiles
     * @return list<array{path: string, original_name: string, mime_type: string, type: string}>
     */
    private function storeEvidenceFiles(array $evidenceFiles): array
    {
        $stored = [];

        foreach (array_slice($evidenceFiles, 0, 5) as $file) {
            $mime = strtolower((string) ($file->getMimeType() ?? $file->getClientMimeType()));
            $originalName = Str::limit(trim($file->getClientOriginalName()) ?: 'bukti-retur', 120, '');

            if (str_starts_with($mime, 'video/')) {
                $relative = Storage::disk('public')->putFile('returns', $file);

                if (is_string($relative) && $relative !== '') {
                    $stored[] = [
                        'path' => '/storage/'.ltrim($relative, '/'),
                        'original_name' => $originalName,
                        'mime_type' => $mime,
                        'type' => 'video',
                    ];
                }

                continue;
            }

            $storedPath = $this->imageOptimizationService->storeUploadedImage($file, 'public', 'returns');

            if ($storedPath !== '') {
                $stored[] = [
                    'path' => $storedPath,
                    'original_name' => $originalName,
                    'mime_type' => str_ends_with($storedPath, '.webp') ? 'image/webp' : ($mime !== '' ? $mime : 'image/jpeg'),
                    'type' => 'image',
                ];
            }
        }

        return $stored;
    }

    private function generateUniqueReturnNumber(): string
    {
        $dateSegment = now('Asia/Jakarta')->format('Ymd');
        $prefix = "RET/{$dateSegment}/";
        $existingToday = ReturnRequest::query()
            ->where('return_number', 'like', "{$prefix}%")
            ->count();

        for ($offset = 1; $offset <= 25; $offset++) {
            $candidate = $prefix.str_pad((string) ($existingToday + $offset), 4, '0', STR_PAD_LEFT);

            if (! ReturnRequest::query()->where('return_number', $candidate)->exists()) {
                return $candidate;
            }
        }

        return $prefix.strtoupper(Str::random(6));
    }

    private function formatIndonesianDate(?DateTimeInterface $date): ?string
    {
        if (! $date instanceof DateTimeInterface) {
            return null;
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

        return $date->format('d').' '.$monthLabel.' '.$date->format('Y').', '.$date->format('H:i').' WIB';
    }
}
