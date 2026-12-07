<?php

namespace Database\Seeders\Promotion;

use App\Enums\Promotion\DiscountType;
use App\Enums\Promotion\VoucherTargetType;
use App\Models\Product\Product;
use App\Models\Promotion\ScheduledDiscount;
use App\Models\Promotion\Voucher;
use Illuminate\Database\Seeder;

class PromotionSeeder extends Seeder
{
    public function run(): void
    {
        Voucher::query()->updateOrCreate(
            ['code' => 'DISKON10K'],
            [
                'name' => 'Potongan Belanja Rp10.000',
                'description' => 'Min. belanja Rp30.000 untuk seluruh produk Kossuma Bogor',
                'target_type' => VoucherTargetType::ProductPrice,
                'discount_type' => DiscountType::FixedAmount,
                'discount_value' => 10000,
                'min_purchase_amount' => 30000,
                'max_discount_amount' => null,
                'applicable_days' => null,
                'usage_limit' => 500,
                'per_user_limit' => 3,
                'starts_at' => now()->subDays(7),
                'expires_at' => now()->addMonths(6),
                'is_active' => true,
            ],
        );

        Voucher::query()->updateOrCreate(
            ['code' => 'GRATISONGKIR'],
            [
                'name' => 'Gratis Ongkos Kirim s.d. Rp15.000',
                'description' => 'Berlaku untuk pengantaran wilayah Kota & Kab. Bogor',
                'target_type' => VoucherTargetType::ShippingCost,
                'discount_type' => DiscountType::FixedAmount,
                'discount_value' => 15000,
                'min_purchase_amount' => 25000,
                'max_discount_amount' => null,
                'applicable_days' => null,
                'usage_limit' => 500,
                'per_user_limit' => 3,
                'starts_at' => now()->subDays(7),
                'expires_at' => now()->addMonths(6),
                'is_active' => true,
            ],
        );

        $fridayPromo = ScheduledDiscount::query()->updateOrCreate(
            ['slug' => 'promo-jumat-berkah'],
            [
                'name' => 'Promo Jumat Berkah',
                'discount_type' => DiscountType::Percentage,
                'discount_value' => 10,
                'max_discount_amount' => 15000,
                'applicable_days' => ['Friday'],
                'specific_dates' => null,
                'start_time' => '06:00:00',
                'end_time' => '21:00:00',
                'starts_at' => now()->subDays(7),
                'ends_at' => now()->addMonths(6),
                'is_active' => true,
            ],
        );

        $sampleProductIds = Product::query()
            ->where('is_active', true)
            ->orderByDesc('sold_count')
            ->limit(4)
            ->pluck('id')
            ->all();

        if ($sampleProductIds !== [] && $fridayPromo->products()->count() === 0) {
            $syncData = [];
            foreach ($sampleProductIds as $productId) {
                $syncData[$productId] = ['quota_limit' => 50, 'sold_count' => 0];
            }

            $fridayPromo->products()->sync($syncData);
        }
    }
}
