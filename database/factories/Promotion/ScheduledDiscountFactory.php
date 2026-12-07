<?php

namespace Database\Factories\Promotion;

use App\Enums\Promotion\DiscountType;
use App\Models\Promotion\ScheduledDiscount;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<ScheduledDiscount>
 */
class ScheduledDiscountFactory extends Factory
{
    protected $model = ScheduledDiscount::class;

    public function definition(): array
    {
        $name = 'Promo '.Str::title(fake()->unique()->words(2, true));

        return [
            'created_by' => null,
            'name' => $name,
            'slug' => Str::slug($name).'-'.fake()->unique()->numerify('###'),
            'discount_type' => DiscountType::Percentage,
            'discount_value' => 15,
            'max_discount_amount' => 15000,
            'applicable_days' => ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'],
            'specific_dates' => null,
            'start_time' => '00:00:00',
            'end_time' => '23:59:59',
            'starts_at' => now()->subDay(),
            'ends_at' => now()->addMonth(),
            'is_active' => true,
        ];
    }

    public function fixedAmount(int $amount): static
    {
        return $this->state(fn (): array => [
            'discount_type' => DiscountType::FixedAmount,
            'discount_value' => $amount,
            'max_discount_amount' => null,
        ]);
    }

    public function inactive(): static
    {
        return $this->state(fn (): array => [
            'is_active' => false,
        ]);
    }
}
