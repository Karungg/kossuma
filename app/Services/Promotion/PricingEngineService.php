<?php

namespace App\Services\Promotion;

use App\Contracts\Promotion\PricingEngineServiceInterface;
use App\Models\Order\Order;
use App\Models\Product\Product;
use App\Models\Promotion\ScheduledDiscount;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PricingEngineService implements PricingEngineServiceInterface
{
    public function resolveForProduct(Product $product, ?CarbonInterface $at = null): array
    {
        $resolved = $this->resolveForProducts([$product], $at);

        return $resolved[$product->id] ?? $this->buildDirectProductPricing($product);
    }

    public function resolveForProducts(iterable $products, ?CarbonInterface $at = null): array
    {
        $productMap = [];

        foreach ($products as $product) {
            $productMap[$product->id] = $product;
        }

        if ($productMap === []) {
            return [];
        }

        $now = ($at ?? now())->copy()->setTimezone('Asia/Jakarta');
        $productIds = array_keys($productMap);
        $activeCampaigns = $this->loadActiveCampaignsForTime($now);

        $campaignsByProduct = [];

        if ($activeCampaigns !== []) {
            $campaignIds = array_keys($activeCampaigns);
            $pivotRows = DB::table('scheduled_discount_product')
                ->whereIn('scheduled_discount_id', $campaignIds)
                ->whereIn('product_id', $productIds)
                ->get(['scheduled_discount_id', 'product_id', 'quota_limit', 'sold_count']);

            foreach ($pivotRows as $row) {
                $quotaLimit = $row->quota_limit !== null ? (int) $row->quota_limit : null;
                $soldCount = (int) $row->sold_count;

                if ($quotaLimit !== null && $soldCount >= $quotaLimit) {
                    continue;
                }

                $campaignId = (int) $row->scheduled_discount_id;
                $productId = (int) $row->product_id;

                if (isset($activeCampaigns[$campaignId])) {
                    $campaignsByProduct[$productId][] = $activeCampaigns[$campaignId];
                }
            }
        }

        $results = [];

        foreach ($productMap as $productId => $product) {
            $results[$productId] = $this->resolveSingleProductWithCampaigns(
                $product,
                $campaignsByProduct[$productId] ?? [],
            );
        }

        return $results;
    }

    public function getActiveDiscountedProductIds(?CarbonInterface $at = null): array
    {
        $now = ($at ?? now())->copy()->setTimezone('Asia/Jakarta');
        $activeCampaigns = $this->loadActiveCampaignsForTime($now);

        if ($activeCampaigns === []) {
            return [];
        }

        return array_values(
            DB::table('scheduled_discount_product')
                ->whereIn('scheduled_discount_id', array_keys($activeCampaigns))
                ->where(static function ($query): void {
                    $query->whereNull('quota_limit')
                        ->orWhereColumn('sold_count', '<', 'quota_limit');
                })
                ->distinct()
                ->pluck('product_id')
                ->map(static fn ($id): int => (int) $id)
                ->all(),
        );
    }

    public function consumeQuotaForOrderItems(array $items): void
    {
        if ($items === []) {
            return;
        }

        usort(
            $items,
            static fn (array $a, array $b): int => [$a['scheduled_discount_id'], $a['product_id']]
                <=> [$b['scheduled_discount_id'], $b['product_id']],
        );

        foreach ($items as $item) {
            $pivot = DB::table('scheduled_discount_product')
                ->where('scheduled_discount_id', $item['scheduled_discount_id'])
                ->where('product_id', $item['product_id'])
                ->lockForUpdate()
                ->first();

            if ($pivot === null) {
                continue;
            }

            $quotaLimit = $pivot->quota_limit !== null ? (int) $pivot->quota_limit : null;
            $soldCount = (int) $pivot->sold_count;

            if ($quotaLimit !== null && ($soldCount + $item['quantity']) > $quotaLimit) {
                throw ValidationException::withMessages([
                    'items' => 'Kuota promo untuk salah satu produk di keranjang Anda sudah habis. Silakan muat ulang halaman checkout.',
                ]);
            }

            DB::table('scheduled_discount_product')
                ->where('id', $pivot->id)
                ->update([
                    'sold_count' => $soldCount + $item['quantity'],
                    'updated_at' => now(),
                ]);
        }
    }

    public function restoreQuotaForOrder(Order $order): void
    {
        $order->loadMissing('items');

        $itemsToRestore = [];

        foreach ($order->items as $item) {
            if ($item->scheduled_discount_id === null || $item->product_id === null) {
                continue;
            }

            $itemsToRestore[] = [
                'scheduled_discount_id' => $item->scheduled_discount_id,
                'product_id' => $item->product_id,
                'quantity' => $item->quantity,
            ];
        }

        if ($itemsToRestore === []) {
            return;
        }

        usort(
            $itemsToRestore,
            static fn (array $a, array $b): int => [$a['scheduled_discount_id'], $a['product_id']]
                <=> [$b['scheduled_discount_id'], $b['product_id']],
        );

        foreach ($itemsToRestore as $item) {
            $pivot = DB::table('scheduled_discount_product')
                ->where('scheduled_discount_id', $item['scheduled_discount_id'])
                ->where('product_id', $item['product_id'])
                ->lockForUpdate()
                ->first();

            if ($pivot === null) {
                continue;
            }

            $nextSoldCount = max(0, (int) $pivot->sold_count - $item['quantity']);

            DB::table('scheduled_discount_product')
                ->where('id', $pivot->id)
                ->update([
                    'sold_count' => $nextSoldCount,
                    'updated_at' => now(),
                ]);
        }
    }

    /**
     * @return array<int, ScheduledDiscount>
     */
    private function loadActiveCampaignsForTime(CarbonInterface $now): array
    {
        $candidates = ScheduledDiscount::query()
            ->where('is_active', true)
            ->where('starts_at', '<=', $now)
            ->where('ends_at', '>=', $now)
            ->get();

        $active = [];

        foreach ($candidates as $campaign) {
            if ($campaign->isActiveAt($now)) {
                $active[$campaign->id] = $campaign;
            }
        }

        return $active;
    }

    /**
     * @param  list<ScheduledDiscount>  $campaigns
     * @return array{
     *     effectivePrice: int,
     *     originalPrice: int|null,
     *     discountPercent: int,
     *     isOnDiscount: bool,
     *     scheduledDiscountId: int|null,
     *     scheduledDiscountName: string|null
     * }
     */
    private function resolveSingleProductWithCampaigns(Product $product, array $campaigns): array
    {
        $directPricing = $this->buildDirectProductPricing($product);

        if ($campaigns === []) {
            return $directPricing;
        }

        $baseNormalPrice = ($product->original_price !== null && $product->original_price > $product->price)
            ? $product->original_price
            : $product->price;

        $bestPrice = $directPricing['effectivePrice'];
        $bestCampaign = null;

        foreach ($campaigns as $campaign) {
            $discountAmount = $campaign->calculateDiscountAmount($baseNormalPrice);
            $candidatePrice = max(100, $baseNormalPrice - $discountAmount);

            if ($candidatePrice < $bestPrice) {
                $bestPrice = $candidatePrice;
                $bestCampaign = $campaign;
            }
        }

        if (! $bestCampaign instanceof ScheduledDiscount) {
            return $directPricing;
        }

        $discountPercent = $baseNormalPrice > 0
            ? (int) round((($baseNormalPrice - $bestPrice) / $baseNormalPrice) * 100)
            : 0;

        return [
            'effectivePrice' => $bestPrice,
            'originalPrice' => $baseNormalPrice > $bestPrice ? $baseNormalPrice : null,
            'discountPercent' => max(0, $discountPercent),
            'isOnDiscount' => $baseNormalPrice > $bestPrice,
            'scheduledDiscountId' => $bestCampaign->id,
            'scheduledDiscountName' => $bestCampaign->name,
        ];
    }

    /**
     * @return array{
     *     effectivePrice: int,
     *     originalPrice: int|null,
     *     discountPercent: int,
     *     isOnDiscount: bool,
     *     scheduledDiscountId: int|null,
     *     scheduledDiscountName: string|null
     * }
     */
    private function buildDirectProductPricing(Product $product): array
    {
        $originalPrice = $product->original_price !== null && $product->original_price > $product->price
            ? $product->original_price
            : null;
        $discountPercent = $originalPrice !== null
            ? (int) round((($originalPrice - $product->price) / $originalPrice) * 100)
            : 0;

        return [
            'effectivePrice' => $product->price,
            'originalPrice' => $originalPrice,
            'discountPercent' => max(0, $discountPercent),
            'isOnDiscount' => $originalPrice !== null,
            'scheduledDiscountId' => null,
            'scheduledDiscountName' => null,
        ];
    }
}
