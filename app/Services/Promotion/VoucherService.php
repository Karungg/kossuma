<?php

namespace App\Services\Promotion;

use App\Contracts\Promotion\VoucherServiceInterface;
use App\Enums\Promotion\DiscountType;
use App\Enums\Promotion\VoucherTargetType;
use App\Models\Order\Order;
use App\Models\Promotion\Voucher;
use App\Models\Promotion\VoucherUsage;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;

class VoucherService implements VoucherServiceInterface
{
    public function getPaginated(array $filters = [], int $perPage = 10): LengthAwarePaginator
    {
        $query = Voucher::query()->latest('id');

        $search = trim((string) ($filters['search'] ?? ''));

        if ($search !== '') {
            $query->where(static function (Builder $searchQuery) use ($search): void {
                $searchQuery
                    ->where('code', 'like', "%{$search}%")
                    ->orWhere('name', 'like', "%{$search}%");
            });
        }

        $status = trim((string) ($filters['status'] ?? ''));

        if ($status === 'active') {
            $query->where('is_active', true)->where('expires_at', '>=', now());
        } elseif ($status === 'inactive') {
            $query->where('is_active', false);
        } elseif ($status === 'expired') {
            $query->where('expires_at', '<', now());
        }

        return $query->paginate($perPage)->withQueryString();
    }

    public function getStats(): array
    {
        $now = now();

        return [
            'total' => Voucher::query()->count(),
            'active' => Voucher::query()
                ->where('is_active', true)
                ->where('starts_at', '<=', $now)
                ->where('expires_at', '>=', $now)
                ->count(),
            'expired' => Voucher::query()->where('expires_at', '<', $now)->count(),
            'total_usages' => VoucherUsage::query()->whereNull('restored_at')->count(),
        ];
    }

    public function create(array $data): Voucher
    {
        /** @var Voucher $voucher */
        $voucher = Voucher::query()->create($this->extractVoucherPayload($data));

        return $voucher;
    }

    public function update(Voucher $voucher, array $data): Voucher
    {
        $voucher->update($this->extractVoucherPayload($data));

        return $voucher->fresh() ?? $voucher;
    }

    public function toggleActive(Voucher $voucher): Voucher
    {
        $voucher->update([
            'is_active' => ! $voucher->is_active,
        ]);

        return $voucher->fresh() ?? $voucher;
    }

    public function delete(Voucher $voucher): void
    {
        $voucher->delete();
    }

    public function listAvailableForCheckout(?User $user, ?CarbonInterface $at = null): array
    {
        $now = $at ?? now();

        $vouchers = Voucher::query()
            ->where('is_active', true)
            ->where('starts_at', '<=', $now)
            ->where('expires_at', '>=', $now)
            ->orderBy('min_purchase_amount')
            ->orderBy('id')
            ->get();

        $userUsageCounts = [];

        if ($user instanceof User && $vouchers->isNotEmpty()) {
            $userUsageCounts = VoucherUsage::query()
                ->where('user_id', $user->id)
                ->whereNull('restored_at')
                ->whereIn('voucher_id', $vouchers->pluck('id')->all())
                ->selectRaw('voucher_id, COUNT(*) as total_used')
                ->groupBy('voucher_id')
                ->pluck('total_used', 'voucher_id')
                ->all();
        }

        $available = [];

        foreach ($vouchers as $voucher) {
            if (! $voucher->hasRemainingQuota() || ! $voucher->isDayAllowed($now)) {
                continue;
            }

            $usedByUser = (int) ($userUsageCounts[$voucher->id] ?? 0);

            if ($usedByUser >= $voucher->per_user_limit) {
                continue;
            }

            $available[] = [
                'id' => (string) $voucher->id,
                'code' => $voucher->code,
                'title' => $voucher->name,
                'description' => $voucher->description ?? $this->buildDefaultDescription($voucher),
                'targetType' => $voucher->target_type->value,
                'discountType' => $voucher->discount_type->value,
                'discountValue' => $voucher->discount_value,
                'maxDiscountAmount' => $voucher->max_discount_amount,
                'minPurchase' => $voucher->min_purchase_amount,
                'remainingQuota' => $voucher->usage_limit !== null
                    ? max(0, $voucher->usage_limit - $voucher->used_count)
                    : null,
                'expiresAt' => $voucher->expires_at->toIso8601String(),
            ];
        }

        return $available;
    }

    public function validateAndCalculate(
        string $code,
        User $user,
        int $subtotal,
        int $shippingFee,
        ?CarbonInterface $at = null,
    ): array {
        $normalizedCode = strtoupper(trim($code));
        $now = $at ?? now();

        $voucher = Voucher::query()
            ->where('code', $normalizedCode)
            ->first();

        if (! $voucher instanceof Voucher) {
            throw ValidationException::withMessages([
                'voucher_code' => 'Kode voucher tidak ditemukan. Periksa kembali penulisan kode Anda.',
            ]);
        }

        $discountAmount = $this->assertVoucherEligibleAndCalculate($voucher, $user, $subtotal, $shippingFee, $now);

        return [
            'voucher' => $voucher,
            'discountAmount' => $discountAmount,
            'formatted' => [
                'id' => (string) $voucher->id,
                'code' => $voucher->code,
                'title' => $voucher->name,
                'description' => $voucher->description ?? $this->buildDefaultDescription($voucher),
                'targetType' => $voucher->target_type->value,
                'discountType' => $voucher->discount_type->value,
                'discountValue' => $voucher->discount_value,
                'maxDiscountAmount' => $voucher->max_discount_amount,
                'minPurchase' => $voucher->min_purchase_amount,
                'discountAmount' => $discountAmount,
            ],
        ];
    }

    public function redeemForOrder(
        string $code,
        User $user,
        Order $order,
        int $subtotal,
        int $shippingFee,
        ?CarbonInterface $at = null,
    ): array {
        $normalizedCode = strtoupper(trim($code));
        $now = $at ?? now();

        $voucher = Voucher::query()
            ->where('code', $normalizedCode)
            ->lockForUpdate()
            ->first();

        if (! $voucher instanceof Voucher) {
            throw ValidationException::withMessages([
                'voucher_code' => 'Kode voucher tidak ditemukan atau sudah tidak berlaku.',
            ]);
        }

        $discountAmount = $this->assertVoucherEligibleAndCalculate($voucher, $user, $subtotal, $shippingFee, $now);

        $voucher->increment('used_count');

        VoucherUsage::query()->create([
            'voucher_id' => $voucher->id,
            'user_id' => $user->id,
            'order_id' => $order->id,
            'discount_amount' => $discountAmount,
            'used_at' => $now,
        ]);

        return [
            'voucher' => $voucher,
            'discountAmount' => $discountAmount,
        ];
    }

    public function restoreForOrder(Order $order): bool
    {
        $usage = VoucherUsage::query()
            ->where('order_id', $order->id)
            ->lockForUpdate()
            ->first();

        if (! $usage instanceof VoucherUsage || $usage->restored_at !== null) {
            return false;
        }

        $voucher = Voucher::query()
            ->whereKey($usage->voucher_id)
            ->lockForUpdate()
            ->first();

        if ($voucher instanceof Voucher && $voucher->used_count > 0) {
            $voucher->forceFill([
                'used_count' => max(0, $voucher->used_count - 1),
            ])->save();
        }

        $usage->forceFill([
            'restored_at' => now(),
        ])->save();

        return true;
    }

    private function assertVoucherEligibleAndCalculate(
        Voucher $voucher,
        User $user,
        int $subtotal,
        int $shippingFee,
        CarbonInterface $now,
    ): int {
        if (! $voucher->is_active) {
            throw ValidationException::withMessages([
                'voucher_code' => 'Voucher ini sedang tidak aktif.',
            ]);
        }

        if ($now->lt($voucher->starts_at)) {
            throw ValidationException::withMessages([
                'voucher_code' => 'Periode penggunaan voucher ini belum dimulai.',
            ]);
        }

        if ($now->gt($voucher->expires_at)) {
            throw ValidationException::withMessages([
                'voucher_code' => 'Masa berlaku voucher ini sudah berakhir.',
            ]);
        }

        if (! $voucher->isDayAllowed($now)) {
            throw ValidationException::withMessages([
                'voucher_code' => 'Voucher ini tidak berlaku pada hari ini.',
            ]);
        }

        if (! $voucher->hasRemainingQuota()) {
            throw ValidationException::withMessages([
                'voucher_code' => 'Kuota pemakaian voucher ini sudah habis.',
            ]);
        }

        $usedByUser = VoucherUsage::query()
            ->where('voucher_id', $voucher->id)
            ->where('user_id', $user->id)
            ->whereNull('restored_at')
            ->count();

        if ($usedByUser >= $voucher->per_user_limit) {
            throw ValidationException::withMessages([
                'voucher_code' => 'Anda sudah mencapai batas pemakaian untuk voucher ini.',
            ]);
        }

        if ($subtotal < $voucher->min_purchase_amount) {
            $minFormatted = 'Rp'.number_format($voucher->min_purchase_amount, 0, ',', '.');

            throw ValidationException::withMessages([
                'voucher_code' => "Minimal belanja untuk voucher ini adalah {$minFormatted}.",
            ]);
        }

        return $voucher->calculateDiscountAmount($subtotal, $shippingFee);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function extractVoucherPayload(array $data): array
    {
        $applicableDays = is_array($data['applicable_days'] ?? null)
            ? array_values(array_filter($data['applicable_days'], static fn ($day): bool => is_string($day) && trim($day) !== ''))
            : [];

        return [
            'code' => strtoupper(trim((string) $data['code'])),
            'name' => trim((string) $data['name']),
            'description' => isset($data['description']) && is_string($data['description']) && trim($data['description']) !== ''
                ? trim($data['description'])
                : null,
            'target_type' => $data['target_type'],
            'discount_type' => $data['discount_type'],
            'discount_value' => (int) $data['discount_value'],
            'min_purchase_amount' => max(0, (int) ($data['min_purchase_amount'] ?? 0)),
            'max_discount_amount' => isset($data['max_discount_amount']) && is_numeric($data['max_discount_amount'])
                ? (int) $data['max_discount_amount']
                : null,
            'applicable_days' => $applicableDays !== [] ? $applicableDays : null,
            'usage_limit' => isset($data['usage_limit']) && is_numeric($data['usage_limit'])
                ? (int) $data['usage_limit']
                : null,
            'per_user_limit' => max(1, (int) ($data['per_user_limit'] ?? 1)),
            'starts_at' => $data['starts_at'],
            'expires_at' => $data['expires_at'],
            'is_active' => (bool) ($data['is_active'] ?? true),
        ];
    }

    private function buildDefaultDescription(Voucher $voucher): string
    {
        $minText = $voucher->min_purchase_amount > 0
            ? 'Min. belanja Rp'.number_format($voucher->min_purchase_amount, 0, ',', '.')
            : 'Tanpa minimal belanja';

        $targetLabel = $voucher->target_type === VoucherTargetType::ShippingCost
            ? 'ongkos kirim'
            : 'total belanja';

        if ($voucher->discount_type === DiscountType::Percentage) {
            $maxText = $voucher->max_discount_amount !== null
                ? ' maks. Rp'.number_format($voucher->max_discount_amount, 0, ',', '.')
                : '';

            return "Potongan {$voucher->discount_value}% {$targetLabel}{$maxText}. {$minText}.";
        }

        $valueFormatted = 'Rp'.number_format($voucher->discount_value, 0, ',', '.');

        return "Potongan {$valueFormatted} {$targetLabel}. {$minText}.";
    }
}
