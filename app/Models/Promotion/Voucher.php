<?php

namespace App\Models\Promotion;

use App\Enums\Promotion\DiscountType;
use App\Enums\Promotion\VoucherTargetType;
use App\Policies\Promotion\VoucherPolicy;
use Carbon\CarbonInterface;
use Database\Factories\Promotion\VoucherFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UsePolicy;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property string $code
 * @property string $name
 * @property string|null $description
 * @property VoucherTargetType $target_type
 * @property DiscountType $discount_type
 * @property int $discount_value
 * @property int $min_purchase_amount
 * @property int|null $max_discount_amount
 * @property list<string>|null $applicable_days
 * @property int|null $usage_limit
 * @property int $used_count
 * @property int $per_user_limit
 * @property CarbonInterface $starts_at
 * @property CarbonInterface $expires_at
 * @property bool $is_active
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 */
#[Fillable([
    'code',
    'name',
    'description',
    'target_type',
    'discount_type',
    'discount_value',
    'min_purchase_amount',
    'max_discount_amount',
    'applicable_days',
    'usage_limit',
    'used_count',
    'per_user_limit',
    'starts_at',
    'expires_at',
    'is_active',
])]
#[UsePolicy(VoucherPolicy::class)]
class Voucher extends Model
{
    /** @use HasFactory<VoucherFactory> */
    use HasFactory;

    protected static function newFactory(): VoucherFactory
    {
        return VoucherFactory::new();
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'target_type' => VoucherTargetType::class,
            'discount_type' => DiscountType::class,
            'discount_value' => 'integer',
            'min_purchase_amount' => 'integer',
            'max_discount_amount' => 'integer',
            'applicable_days' => 'array',
            'usage_limit' => 'integer',
            'used_count' => 'integer',
            'per_user_limit' => 'integer',
            'starts_at' => 'datetime',
            'expires_at' => 'datetime',
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return HasMany<VoucherUsage, $this>
     */
    public function usages(): HasMany
    {
        return $this->hasMany(VoucherUsage::class);
    }

    public function hasRemainingQuota(): bool
    {
        if ($this->usage_limit === null) {
            return true;
        }

        return $this->used_count < $this->usage_limit;
    }

    public function isDayAllowed(CarbonInterface $at): bool
    {
        $applicableDays = is_array($this->applicable_days) ? $this->applicable_days : [];

        if ($applicableDays === []) {
            return true;
        }

        $dayName = $at->copy()->setTimezone('Asia/Jakarta')->format('l');

        return in_array($dayName, $applicableDays, true);
    }

    public function calculateDiscountAmount(int $subtotal, int $shippingFee): int
    {
        if ($subtotal < $this->min_purchase_amount) {
            return 0;
        }

        $targetAmount = $this->target_type === VoucherTargetType::ShippingCost
            ? $shippingFee
            : $subtotal;

        if ($targetAmount <= 0 || $this->discount_value <= 0) {
            return 0;
        }

        if ($this->discount_type === DiscountType::Percentage) {
            $raw = (int) floor(($targetAmount * min(100, $this->discount_value)) / 100);

            if ($this->max_discount_amount !== null && $this->max_discount_amount > 0) {
                $raw = min($raw, $this->max_discount_amount);
            }

            return min($targetAmount, max(0, $raw));
        }

        return min($targetAmount, max(0, $this->discount_value));
    }
}
