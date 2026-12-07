<?php

namespace App\Http\Controllers\Promotion;

use App\Contracts\Promotion\ScheduledDiscountServiceInterface;
use App\Http\Controllers\Controller;
use App\Http\Requests\Promotion\StoreScheduledDiscountRequest;
use App\Http\Requests\Promotion\UpdateScheduledDiscountRequest;
use App\Models\Promotion\ScheduledDiscount;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class AdminScheduledDiscountController extends Controller
{
    public function __construct(
        public readonly ScheduledDiscountServiceInterface $scheduledDiscountService,
    ) {}

    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', ScheduledDiscount::class);

        $filters = [
            'search' => trim((string) $request->query('search', '')),
            'status' => trim((string) $request->query('status', '')),
        ];

        $now = now()->setTimezone('Asia/Jakarta');
        $paginator = $this->scheduledDiscountService->getPaginated($filters, 10);
        $items = collect($paginator->items())->map(static fn (ScheduledDiscount $discount): array => [
            'id' => $discount->id,
            'name' => $discount->name,
            'slug' => $discount->slug,
            'discountType' => $discount->discount_type->value,
            'discountTypeLabel' => $discount->discount_type->label(),
            'discountValue' => $discount->discount_value,
            'maxDiscountAmount' => $discount->max_discount_amount,
            'applicableDays' => $discount->applicable_days,
            'specificDates' => $discount->specific_dates ?? [],
            'startTime' => substr((string) $discount->start_time, 0, 5),
            'endTime' => substr((string) $discount->end_time, 0, 5),
            'startsAt' => $discount->starts_at->setTimezone('Asia/Jakarta')->format('d M Y H:i'),
            'endsAt' => $discount->ends_at->setTimezone('Asia/Jakarta')->format('d M Y H:i'),
            'isActive' => $discount->is_active,
            'isRunningNow' => $discount->isActiveAt($now),
            'productsCount' => (int) ($discount->getAttribute('products_count') ?? 0),
        ])->values()->all();

        return Inertia::render('admin/promotions/scheduled-discounts/index', [
            'discounts' => [
                'data' => $items,
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'total' => $paginator->total(),
                'links' => [],
            ],
            'stats' => $this->scheduledDiscountService->getStats(),
            'filters' => array_filter($filters, static fn (string $value): bool => $value !== ''),
        ]);
    }

    public function create(): Response
    {
        Gate::authorize('create', ScheduledDiscount::class);

        return Inertia::render('admin/promotions/scheduled-discounts/create', [
            'options' => $this->scheduledDiscountService->getFormOptions(),
        ]);
    }

    public function store(StoreScheduledDiscountRequest $request): RedirectResponse
    {
        Gate::authorize('create', ScheduledDiscount::class);

        /** @var User $admin */
        $admin = $request->user();
        $discount = $this->scheduledDiscountService->create($admin, $request->validated());

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => "Promo terjadwal \"{$discount->name}\" berhasil dibuat.",
        ]);

        return to_route('admin.scheduled-discounts.index');
    }

    public function edit(ScheduledDiscount $scheduledDiscount): Response
    {
        Gate::authorize('update', $scheduledDiscount);

        $pivotRows = DB::table('scheduled_discount_product')
            ->where('scheduled_discount_id', $scheduledDiscount->id)
            ->get(['product_id', 'quota_limit', 'sold_count']);

        return Inertia::render('admin/promotions/scheduled-discounts/edit', [
            'discount' => [
                'id' => $scheduledDiscount->id,
                'name' => $scheduledDiscount->name,
                'slug' => $scheduledDiscount->slug,
                'discountType' => $scheduledDiscount->discount_type->value,
                'discountValue' => $scheduledDiscount->discount_value,
                'maxDiscountAmount' => $scheduledDiscount->max_discount_amount,
                'applicableDays' => $scheduledDiscount->applicable_days,
                'specificDates' => $scheduledDiscount->specific_dates ?? [],
                'startTime' => substr((string) $scheduledDiscount->start_time, 0, 5),
                'endTime' => substr((string) $scheduledDiscount->end_time, 0, 5),
                'startsAt' => $scheduledDiscount->starts_at->setTimezone('Asia/Jakarta')->format('Y-m-d\TH:i'),
                'endsAt' => $scheduledDiscount->ends_at->setTimezone('Asia/Jakarta')->format('Y-m-d\TH:i'),
                'isActive' => $scheduledDiscount->is_active,
                'products' => $pivotRows->map(static fn (object $row): array => [
                    'product_id' => (int) $row->product_id,
                    'quota_limit' => $row->quota_limit !== null ? (int) $row->quota_limit : null,
                    'sold_count' => (int) $row->sold_count,
                ])->values()->all(),
            ],
            'options' => $this->scheduledDiscountService->getFormOptions(),
        ]);
    }

    public function update(UpdateScheduledDiscountRequest $request, ScheduledDiscount $scheduledDiscount): RedirectResponse
    {
        Gate::authorize('update', $scheduledDiscount);

        $updated = $this->scheduledDiscountService->update($scheduledDiscount, $request->validated());

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => "Promo terjadwal \"{$updated->name}\" berhasil diperbarui.",
        ]);

        return to_route('admin.scheduled-discounts.index');
    }

    public function toggle(ScheduledDiscount $scheduledDiscount): RedirectResponse
    {
        Gate::authorize('update', $scheduledDiscount);

        $updated = $this->scheduledDiscountService->toggleActive($scheduledDiscount);

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => $updated->is_active
                ? "Promo \"{$updated->name}\" diaktifkan."
                : "Promo \"{$updated->name}\" dinonaktifkan.",
        ]);

        return back();
    }

    public function destroy(ScheduledDiscount $scheduledDiscount): RedirectResponse
    {
        Gate::authorize('delete', $scheduledDiscount);

        $name = $scheduledDiscount->name;
        $this->scheduledDiscountService->delete($scheduledDiscount);

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => "Promo terjadwal \"{$name}\" berhasil dihapus.",
        ]);

        return to_route('admin.scheduled-discounts.index');
    }
}
