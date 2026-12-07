<?php

namespace App\Services\Promotion;

use App\Concerns\GeneratesUniqueSlug;
use App\Contracts\Promotion\ScheduledDiscountServiceInterface;
use App\Models\Product\Product;
use App\Models\Promotion\ScheduledDiscount;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class ScheduledDiscountService implements ScheduledDiscountServiceInterface
{
    use GeneratesUniqueSlug;

    /**
     * @var list<array{value: string, label: string}>
     */
    private const array DAY_OPTIONS = [
        ['value' => 'Monday', 'label' => 'Senin'],
        ['value' => 'Tuesday', 'label' => 'Selasa'],
        ['value' => 'Wednesday', 'label' => 'Rabu'],
        ['value' => 'Thursday', 'label' => 'Kamis'],
        ['value' => 'Friday', 'label' => 'Jumat'],
        ['value' => 'Saturday', 'label' => 'Sabtu'],
        ['value' => 'Sunday', 'label' => 'Minggu'],
    ];

    public function getPaginated(array $filters = [], int $perPage = 10): LengthAwarePaginator
    {
        $query = ScheduledDiscount::query()
            ->withCount('products')
            ->latest('id');

        $search = trim((string) ($filters['search'] ?? ''));

        if ($search !== '') {
            $query->where(static function (Builder $searchQuery) use ($search): void {
                $searchQuery
                    ->where('name', 'like', "%{$search}%")
                    ->orWhere('slug', 'like', "%{$search}%");
            });
        }

        $status = trim((string) ($filters['status'] ?? ''));

        if ($status === 'active') {
            $query->where('is_active', true);
        } elseif ($status === 'inactive') {
            $query->where('is_active', false);
        }

        return $query->paginate($perPage)->withQueryString();
    }

    public function getStats(): array
    {
        $now = now()->setTimezone('Asia/Jakarta');
        $all = ScheduledDiscount::query()->get();
        $runningNow = $all->filter(static fn (ScheduledDiscount $discount): bool => $discount->isActiveAt($now))->count();

        return [
            'total' => $all->count(),
            'active' => $all->where('is_active', true)->count(),
            'running_now' => $runningNow,
            'products_covered' => (int) DB::table('scheduled_discount_product')->distinct('product_id')->count('product_id'),
        ];
    }

    public function getFormOptions(): array
    {
        $products = array_values(
            Product::query()
                ->orderBy('name')
                ->get(['id', 'name', 'sku', 'price', 'stock'])
                ->map(static fn (Product $product): array => [
                    'id' => $product->id,
                    'name' => $product->name,
                    'sku' => $product->sku,
                    'price' => $product->price,
                    'stock' => $product->stock,
                ])
                ->all(),
        );

        return [
            'products' => $products,
            'days' => self::DAY_OPTIONS,
        ];
    }

    public function create(User $admin, array $data): ScheduledDiscount
    {
        return DB::transaction(function () use ($admin, $data): ScheduledDiscount {
            $slug = $this->resolveUniqueSlug(
                modelClass: ScheduledDiscount::class,
                slug: isset($data['slug']) && is_string($data['slug']) ? trim($data['slug']) : null,
                fallbackSource: trim((string) $data['name']),
                defaultSlug: 'promo',
            );

            /** @var ScheduledDiscount $discount */
            $discount = ScheduledDiscount::query()->create([
                'created_by' => $admin->id,
                'name' => trim((string) $data['name']),
                'slug' => $slug,
                'discount_type' => $data['discount_type'],
                'discount_value' => (int) $data['discount_value'],
                'max_discount_amount' => isset($data['max_discount_amount']) && is_numeric($data['max_discount_amount'])
                    ? (int) $data['max_discount_amount']
                    : null,
                'applicable_days' => array_values($data['applicable_days'] ?? []),
                'specific_dates' => $this->normalizeDates($data['specific_dates'] ?? null),
                'start_time' => $this->normalizeTime((string) ($data['start_time'] ?? '00:00')),
                'end_time' => $this->normalizeTime((string) ($data['end_time'] ?? '23:59')),
                'starts_at' => $data['starts_at'],
                'ends_at' => $data['ends_at'],
                'is_active' => (bool) ($data['is_active'] ?? true),
            ]);

            $this->syncProducts($discount, is_array($data['products'] ?? null) ? $data['products'] : []);

            return $discount->load('products:id,name,sku,price,stock');
        });
    }

    public function update(ScheduledDiscount $discount, array $data): ScheduledDiscount
    {
        return DB::transaction(function () use ($discount, $data): ScheduledDiscount {
            $slug = $this->resolveUniqueSlug(
                modelClass: ScheduledDiscount::class,
                slug: isset($data['slug']) && is_string($data['slug']) ? trim($data['slug']) : $discount->slug,
                fallbackSource: trim((string) $data['name']),
                defaultSlug: 'promo',
                ignoreId: $discount->id,
            );

            $discount->update([
                'name' => trim((string) $data['name']),
                'slug' => $slug,
                'discount_type' => $data['discount_type'],
                'discount_value' => (int) $data['discount_value'],
                'max_discount_amount' => isset($data['max_discount_amount']) && is_numeric($data['max_discount_amount'])
                    ? (int) $data['max_discount_amount']
                    : null,
                'applicable_days' => array_values($data['applicable_days'] ?? []),
                'specific_dates' => $this->normalizeDates($data['specific_dates'] ?? null),
                'start_time' => $this->normalizeTime((string) ($data['start_time'] ?? '00:00')),
                'end_time' => $this->normalizeTime((string) ($data['end_time'] ?? '23:59')),
                'starts_at' => $data['starts_at'],
                'ends_at' => $data['ends_at'],
                'is_active' => (bool) ($data['is_active'] ?? true),
            ]);

            $this->syncProducts($discount, is_array($data['products'] ?? null) ? $data['products'] : []);

            return $discount->fresh(['products:id,name,sku,price,stock']) ?? $discount;
        });
    }

    public function toggleActive(ScheduledDiscount $discount): ScheduledDiscount
    {
        $discount->update([
            'is_active' => ! $discount->is_active,
        ]);

        return $discount->fresh() ?? $discount;
    }

    public function delete(ScheduledDiscount $discount): void
    {
        $discount->delete();
    }

    /**
     * @param  array<int, mixed>  $products
     */
    private function syncProducts(ScheduledDiscount $discount, array $products): void
    {
        $existingSoldCounts = DB::table('scheduled_discount_product')
            ->where('scheduled_discount_id', $discount->id)
            ->pluck('sold_count', 'product_id')
            ->all();

        $syncPayload = [];

        foreach ($products as $entry) {
            if (! is_array($entry) || ! isset($entry['product_id'])) {
                continue;
            }

            $productId = (int) $entry['product_id'];
            $quotaLimit = isset($entry['quota_limit']) && is_numeric($entry['quota_limit'])
                ? max(1, (int) $entry['quota_limit'])
                : null;

            $syncPayload[$productId] = [
                'quota_limit' => $quotaLimit,
                'sold_count' => (int) ($existingSoldCounts[$productId] ?? 0),
            ];
        }

        $discount->products()->sync($syncPayload);
    }

    /**
     * @return list<string>|null
     */
    private function normalizeDates(mixed $dates): ?array
    {
        if (! is_array($dates)) {
            return null;
        }

        $normalized = array_values(array_unique(array_filter(
            array_map(static fn ($date): string => is_string($date) ? trim($date) : '', $dates),
            static fn (string $date): bool => preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) === 1,
        )));

        return $normalized !== [] ? $normalized : null;
    }

    private function normalizeTime(string $time): string
    {
        $trimmed = trim($time);

        if (strlen($trimmed) === 5) {
            return $trimmed.':00';
        }

        return $trimmed !== '' ? $trimmed : '00:00:00';
    }
}
