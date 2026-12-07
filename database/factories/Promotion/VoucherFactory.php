<?php

namespace Database\Factories\Promotion;

use App\Enums\Promotion\DiscountType;
use App\Enums\Promotion\VoucherTargetType;
use App\Models\Promotion\Voucher;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Voucher>
 */
class VoucherFactory extends Factory
{
    protected $model = Voucher::class;

    public function definition(): array
    {
        return [
            'code' => strtoupper('KSM'.Str::random(6)),
            'name' => 'Potongan Belanja Kossuma',
            'description' => 'Promo voucher belanja untuk anggota dan pelanggan Kossuma Bogor.',
            'target_type' => VoucherTargetType::ProductPrice,
            'discount_type' => DiscountType::FixedAmount,
            'discount_value' => 10000,
            'min_purchase_amount' => 30000,
            'max_discount_amount' => null,
            'applicable_days' => null,
            'usage_limit' => 100,
            'used_count' => 0,
            'per_user_limit' => 1,
            'starts_at' => now()->subDay(),
            'expires_at' => now()->addMonth(),
            'is_active' => true,
        ];
    }

    public function shipping(int $amount = 15000): static
    {
        return $this->state(fn (): array => [
            'target_type' => VoucherTargetType::ShippingCost,
            'discount_type' => DiscountType::FixedAmount,
            'discount_value' => $amount,
            'max_discount_amount' => null,
        ]);
    }

    public function percentage(int $percent, ?int $maxDiscount = null): static
    {
        return $this->state(fn (): array => [
            'discount_type' => DiscountType::Percentage,
            'discount_value' => $percent,
            'max_discount_amount' => $maxDiscount,
        ]);
    }

    public function expired(): static
    {
        return $this->state(fn (): array => [
            'starts_at' => now()->subMonths(2),
            'expires_at' => now()->subDay(),
        ]);
    }
}
