<?php

namespace App\Contracts\Promotion;

use App\Models\Promotion\ScheduledDiscount;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

interface ScheduledDiscountServiceInterface
{
    /**
     * @param  array<string, mixed>  $filters
     * @return LengthAwarePaginator<int, ScheduledDiscount>
     */
    public function getPaginated(array $filters = [], int $perPage = 10): LengthAwarePaginator;

    /**
     * @return array{total: int, active: int, running_now: int, products_covered: int}
     */
    public function getStats(): array;

    /**
     * @return array{
     *     products: list<array{id: int, name: string, sku: string|null, price: int, stock: int}>,
     *     days: list<array{value: string, label: string}>
     * }
     */
    public function getFormOptions(): array;

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(User $admin, array $data): ScheduledDiscount;

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(ScheduledDiscount $discount, array $data): ScheduledDiscount;

    public function toggleActive(ScheduledDiscount $discount): ScheduledDiscount;

    public function delete(ScheduledDiscount $discount): void;
}
