<?php

namespace App\Models\Promotion;

use App\Enums\Promotion\DiscountType;
use App\Models\Product\Product;
use App\Models\User;
use App\Policies\Promotion\ScheduledDiscountPolicy;
use Carbon\CarbonInterface;
use Database\Factories\Promotion\ScheduledDiscountFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UsePolicy;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * @property int $id
 * @property string|null $created_by
 * @property string $name
 * @property string $slug
 * @property DiscountType $discount_type
 * @property int $discount_value
 * @property int|null $max_discount_amount
 * @property list<string> $applicable_days
 * @property list<string>|null $specific_dates
 * @property string $start_time
 * @property string $end_time
 * @property CarbonInterface $starts_at
 * @property CarbonInterface $ends_at
 * @property bool $is_active
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 */
#[Fillable([
    'created_by',
    'name',
    'slug',
    'discount_type',
    'discount_value',
    'max_discount_amount',
    'applicable_days',
    'specific_dates',
    'start_time',
    'end_time',
    'starts_at',
    'ends_at',
    'is_active',
])]
#[UsePolicy(ScheduledDiscountPolicy::class)]
class ScheduledDiscount extends Model
{
    /** @use HasFactory<ScheduledDiscountFactory> */
    use HasFactory;

    protected static function newFactory(): ScheduledDiscountFactory
    {
        return ScheduledDiscountFactory::new();
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'discount_type' => DiscountType::class,
            'discount_value' => 'integer',
            'max_discount_amount' => 'integer',
            'applicable_days' => 'array',
            'specific_dates' => 'array',
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return BelongsToMany<Product, $this>
     */
    public function products(): BelongsToMany
    {
        return $this->belongsToMany(Product::class, 'scheduled_discount_product')
            ->withPivot(['quota_limit', 'sold_count'])
            ->withTimestamps();
    }

    public function isActiveAt(CarbonInterface $at): bool
    {
        if (! $this->is_active) {
            return false;
        }

        if ($at->lt($this->starts_at) || $at->gt($this->ends_at)) {
            return false;
        }

        $localTime = $at->copy()->setTimezone('Asia/Jakarta');
        $currentTime = $localTime->format('H:i:s');
        $startTime = $this->normalizeTime($this->start_time, '00:00:00');
        $endTime = $this->normalizeTime($this->end_time, '23:59:59');

        if ($currentTime < $startTime || $currentTime > $endTime) {
            return false;
        }

        $specificDates = is_array($this->specific_dates) ? $this->specific_dates : [];
        $todayDate = $localTime->format('Y-m-d');

        if ($specificDates !== [] && in_array($todayDate, $specificDates, true)) {
            return true;
        }

        $applicableDays = $this->applicable_days;

        if ($applicableDays === []) {
            return $specificDates === [];
        }

        $dayName = $localTime->format('l');

        return in_array($dayName, $applicableDays, true);
    }

    public function calculateDiscountAmount(int $basePrice): int
    {
        if ($basePrice <= 0 || $this->discount_value <= 0) {
            return 0;
        }

        if ($this->discount_type === DiscountType::Percentage) {
            $rawDiscount = (int) floor(($basePrice * min(99, $this->discount_value)) / 100);

            if ($this->max_discount_amount !== null && $this->max_discount_amount > 0) {
                $rawDiscount = min($rawDiscount, $this->max_discount_amount);
            }

            return min($basePrice, max(0, $rawDiscount));
        }

        return min($basePrice, max(0, $this->discount_value));
    }

    private function normalizeTime(?string $time, string $fallback): string
    {
        if (! is_string($time) || trim($time) === '') {
            return $fallback;
        }

        $trimmed = trim($time);

        if (strlen($trimmed) === 5) {
            return $trimmed.':00';
        }

        return $trimmed;
    }
}
