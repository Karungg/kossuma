<?php

namespace App\Services\Customer;

use App\Contracts\Customer\CustomerAddressServiceInterface;
use App\Models\User;
use App\Models\UserAddress;
use Illuminate\Support\Facades\DB;

class CustomerAddressService implements CustomerAddressServiceInterface
{
    public function listFormattedForUser(User $user): array
    {
        return array_values(
            $user->addresses()
                ->get()
                ->map(fn (UserAddress $address): array => [
                    'id' => (string) $address->id,
                    'label' => $address->label,
                    'recipientName' => $address->recipient_name,
                    'phone' => $address->phone,
                    'provinceName' => $address->province_name,
                    'cityName' => $address->city_name,
                    'districtName' => $address->district_name,
                    'postalCode' => $address->postal_code,
                    'fullAddress' => $address->full_address,
                    'courierNotes' => $address->courier_notes ?? '',
                    'latitude' => $address->latitude,
                    'longitude' => $address->longitude,
                    'isDefault' => $address->is_default,
                ])
                ->all()
        );
    }

    public function create(User $user, array $data): UserAddress
    {
        return DB::transaction(function () use ($user, $data): UserAddress {
            $hasExisting = $user->addresses()->exists();
            $shouldBeDefault = ! $hasExisting || (bool) ($data['is_default'] ?? false);

            if ($shouldBeDefault && $hasExisting) {
                $user->addresses()->update(['is_default' => false]);
            }

            /** @var UserAddress $address */
            $address = $user->addresses()->create([
                'label' => trim($data['label']),
                'recipient_name' => trim($data['recipient_name']),
                'phone' => trim($data['phone']),
                'province_name' => trim($data['province_name']),
                'city_name' => trim($data['city_name']),
                'district_name' => trim($data['district_name']),
                'postal_code' => trim($data['postal_code']),
                'full_address' => trim($data['full_address']),
                'courier_notes' => $this->nullableTrim($data['courier_notes'] ?? null),
                'latitude' => round($data['latitude'], 8),
                'longitude' => round($data['longitude'], 8),
                'is_default' => $shouldBeDefault,
            ]);

            return $address;
        });
    }

    public function update(User $user, UserAddress $address, array $data): UserAddress
    {
        return DB::transaction(function () use ($user, $address, $data): UserAddress {
            $wantsDefault = (bool) ($data['is_default'] ?? $address->is_default);
            $otherCount = $user->addresses()->where('id', '!=', $address->id)->count();

            if ($otherCount === 0) {
                $wantsDefault = true;
            }

            if ($wantsDefault) {
                $user->addresses()->where('id', '!=', $address->id)->update(['is_default' => false]);
            } elseif ($address->is_default) {
                $replacement = $user->addresses()
                    ->where('id', '!=', $address->id)
                    ->orderByDesc('updated_at')
                    ->first();

                if ($replacement instanceof UserAddress) {
                    $replacement->forceFill(['is_default' => true])->save();
                }
            }

            $address->fill([
                'label' => trim($data['label']),
                'recipient_name' => trim($data['recipient_name']),
                'phone' => trim($data['phone']),
                'province_name' => trim($data['province_name']),
                'city_name' => trim($data['city_name']),
                'district_name' => trim($data['district_name']),
                'postal_code' => trim($data['postal_code']),
                'full_address' => trim($data['full_address']),
                'courier_notes' => $this->nullableTrim($data['courier_notes'] ?? null),
                'latitude' => round($data['latitude'], 8),
                'longitude' => round($data['longitude'], 8),
                'is_default' => $wantsDefault,
            ]);
            $address->save();

            return $address->fresh() ?? $address;
        });
    }

    public function setDefault(User $user, UserAddress $address): UserAddress
    {
        return DB::transaction(function () use ($user, $address): UserAddress {
            $user->addresses()->where('id', '!=', $address->id)->update(['is_default' => false]);
            $address->forceFill(['is_default' => true])->save();

            return $address->fresh() ?? $address;
        });
    }

    public function delete(User $user, UserAddress $address): void
    {
        DB::transaction(function () use ($user, $address): void {
            $wasDefault = $address->is_default;
            $address->delete();

            if ($wasDefault) {
                $nextDefault = $user->addresses()->orderByDesc('updated_at')->first();

                if ($nextDefault instanceof UserAddress) {
                    $nextDefault->forceFill(['is_default' => true])->save();
                }
            }
        });
    }

    private function nullableTrim(?string $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $trimmed = trim($value);

        return $trimmed !== '' ? $trimmed : null;
    }
}
