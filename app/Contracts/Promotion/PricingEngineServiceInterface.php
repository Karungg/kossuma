<?php

namespace App\Contracts\Promotion;

use App\Models\Order\Order;
use App\Models\Product\Product;
use Carbon\CarbonInterface;

interface PricingEngineServiceInterface
{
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
    public function resolveForProduct(Product $product, ?CarbonInterface $at = null): array;

    /**
     * @param  iterable<int, Product>  $products
     * @return array<int, array{
     *     effectivePrice: int,
     *     originalPrice: int|null,
     *     discountPercent: int,
     *     isOnDiscount: bool,
     *     scheduledDiscountId: int|null,
     *     scheduledDiscountName: string|null
     * }>
     */
    public function resolveForProducts(iterable $products, ?CarbonInterface $at = null): array;

    /**
     * @return list<int>
     */
    public function getActiveDiscountedProductIds(?CarbonInterface $at = null): array;

    /**
     * @param  list<array{scheduled_discount_id: int, product_id: int, quantity: int}>  $items
     */
    public function consumeQuotaForOrderItems(array $items): void;

    public function restoreQuotaForOrder(Order $order): void;
}
