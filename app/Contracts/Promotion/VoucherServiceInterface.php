<?php

namespace App\Contracts\Promotion;

use App\Models\Order\Order;
use App\Models\Promotion\Voucher;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

interface VoucherServiceInterface
{
    /**
     * @param  array<string, mixed>  $filters
     * @return LengthAwarePaginator<int, Voucher>
     */
    public function getPaginated(array $filters = [], int $perPage = 10): LengthAwarePaginator;

    /**
     * @return array{total: int, active: int, expired: int, total_usages: int}
     */
    public function getStats(): array;

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): Voucher;

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Voucher $voucher, array $data): Voucher;

    public function toggleActive(Voucher $voucher): Voucher;

    public function delete(Voucher $voucher): void;

    /**
     * @return list<array{
     *     id: string,
     *     code: string,
     *     title: string,
     *     description: string,
     *     targetType: string,
     *     discountType: string,
     *     discountValue: int,
     *     maxDiscountAmount: int|null,
     *     minPurchase: int,
     *     remainingQuota: int|null,
     *     expiresAt: string|null
     * }>
     */
    public function listAvailableForCheckout(?User $user, ?CarbonInterface $at = null): array;

    /**
     * @return array{
     *     voucher: Voucher,
     *     discountAmount: int,
     *     formatted: array{
     *         id: string,
     *         code: string,
     *         title: string,
     *         description: string,
     *         targetType: string,
     *         discountType: string,
     *         discountValue: int,
     *         maxDiscountAmount: int|null,
     *         minPurchase: int,
     *         discountAmount: int
     *     }
     * }
     */
    public function validateAndCalculate(
        string $code,
        User $user,
        int $subtotal,
        int $shippingFee,
        ?CarbonInterface $at = null,
    ): array;

    /**
     * @return array{voucher: Voucher, discountAmount: int}
     */
    public function redeemForOrder(
        string $code,
        User $user,
        Order $order,
        int $subtotal,
        int $shippingFee,
        ?CarbonInterface $at = null,
    ): array;

    public function restoreForOrder(Order $order): bool;
}
