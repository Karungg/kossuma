<?php

namespace App\Http\Controllers\Promotion;

use App\Contracts\Promotion\VoucherServiceInterface;
use App\Http\Controllers\Controller;
use App\Http\Requests\Promotion\StoreVoucherRequest;
use App\Http\Requests\Promotion\UpdateVoucherRequest;
use App\Models\Promotion\Voucher;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class AdminVoucherController extends Controller
{
    public function __construct(
        public readonly VoucherServiceInterface $voucherService,
    ) {}

    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', Voucher::class);

        $filters = [
            'search' => trim((string) $request->query('search', '')),
            'status' => trim((string) $request->query('status', '')),
        ];

        $now = now();
        $paginator = $this->voucherService->getPaginated($filters, 10);
        $items = collect($paginator->items())->map(static fn (Voucher $voucher): array => [
            'id' => $voucher->id,
            'code' => $voucher->code,
            'name' => $voucher->name,
            'description' => $voucher->description ?? '',
            'targetType' => $voucher->target_type->value,
            'targetTypeLabel' => $voucher->target_type->label(),
            'discountType' => $voucher->discount_type->value,
            'discountTypeLabel' => $voucher->discount_type->label(),
            'discountValue' => $voucher->discount_value,
            'minPurchaseAmount' => $voucher->min_purchase_amount,
            'maxDiscountAmount' => $voucher->max_discount_amount,
            'applicableDays' => $voucher->applicable_days ?? [],
            'usageLimit' => $voucher->usage_limit,
            'usedCount' => $voucher->used_count,
            'perUserLimit' => $voucher->per_user_limit,
            'startsAt' => $voucher->starts_at->setTimezone('Asia/Jakarta')->format('d M Y H:i'),
            'expiresAt' => $voucher->expires_at->setTimezone('Asia/Jakarta')->format('d M Y H:i'),
            'isActive' => $voucher->is_active,
            'isExpired' => $voucher->expires_at->lt($now),
        ])->values()->all();

        return Inertia::render('admin/promotions/vouchers/index', [
            'vouchers' => [
                'data' => $items,
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'total' => $paginator->total(),
                'links' => [],
            ],
            'stats' => $this->voucherService->getStats(),
            'filters' => array_filter($filters, static fn (string $value): bool => $value !== ''),
        ]);
    }

    public function create(): Response
    {
        Gate::authorize('create', Voucher::class);

        return Inertia::render('admin/promotions/vouchers/create');
    }

    public function store(StoreVoucherRequest $request): RedirectResponse
    {
        Gate::authorize('create', Voucher::class);

        $voucher = $this->voucherService->create($request->validated());

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => "Voucher \"{$voucher->code}\" berhasil dibuat.",
        ]);

        return to_route('admin.vouchers.index');
    }

    public function edit(Voucher $voucher): Response
    {
        Gate::authorize('update', $voucher);

        return Inertia::render('admin/promotions/vouchers/edit', [
            'voucher' => [
                'id' => $voucher->id,
                'code' => $voucher->code,
                'name' => $voucher->name,
                'description' => $voucher->description ?? '',
                'targetType' => $voucher->target_type->value,
                'discountType' => $voucher->discount_type->value,
                'discountValue' => $voucher->discount_value,
                'minPurchaseAmount' => $voucher->min_purchase_amount,
                'maxDiscountAmount' => $voucher->max_discount_amount,
                'applicableDays' => $voucher->applicable_days ?? [],
                'usageLimit' => $voucher->usage_limit,
                'usedCount' => $voucher->used_count,
                'perUserLimit' => $voucher->per_user_limit,
                'startsAt' => $voucher->starts_at->setTimezone('Asia/Jakarta')->format('Y-m-d\TH:i'),
                'expiresAt' => $voucher->expires_at->setTimezone('Asia/Jakarta')->format('Y-m-d\TH:i'),
                'isActive' => $voucher->is_active,
            ],
        ]);
    }

    public function update(UpdateVoucherRequest $request, Voucher $voucher): RedirectResponse
    {
        Gate::authorize('update', $voucher);

        $updated = $this->voucherService->update($voucher, $request->validated());

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => "Voucher \"{$updated->code}\" berhasil diperbarui.",
        ]);

        return to_route('admin.vouchers.index');
    }

    public function toggle(Voucher $voucher): RedirectResponse
    {
        Gate::authorize('update', $voucher);

        $updated = $this->voucherService->toggleActive($voucher);

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => $updated->is_active
                ? "Voucher \"{$updated->code}\" diaktifkan."
                : "Voucher \"{$updated->code}\" dinonaktifkan.",
        ]);

        return back();
    }

    public function destroy(Voucher $voucher): RedirectResponse
    {
        Gate::authorize('delete', $voucher);

        $code = $voucher->code;
        $this->voucherService->delete($voucher);

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => "Voucher \"{$code}\" berhasil dihapus.",
        ]);

        return to_route('admin.vouchers.index');
    }
}
