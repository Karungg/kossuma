<?php

namespace App\Services\OfficeSetting;

use App\Contracts\OfficeSetting\OfficeSettingServiceInterface;
use App\Models\OfficeSetting\OfficeSetting;
use Illuminate\Support\Facades\DB;

class OfficeSettingService implements OfficeSettingServiceInterface
{
    /**
     * @return array<string, mixed>
     */
    private const array DEFAULT_ATTRIBUTES = [
        'name' => 'Kossuma Kota Bogor (Head Office)',
        'phone' => '081288440001',
        'province_name' => 'Jawa Barat',
        'city_name' => 'Kota Bogor',
        'district_name' => 'Bogor Tengah',
        'postal_code' => '16114',
        'full_address' => 'Jl. Merdeka No. 22, Kel. Ciwaringin',
        'latitude' => -6.5971469,
        'longitude' => 106.7918890,
        'operating_hours' => 'Senin – Sabtu, 08:00 – 17:00 WIB',
    ];

    public function get(): OfficeSetting
    {
        $existing = OfficeSetting::query()->orderBy('id')->first();

        if ($existing instanceof OfficeSetting) {
            return $existing;
        }

        return DB::transaction(function (): OfficeSetting {
            $locked = OfficeSetting::query()->orderBy('id')->lockForUpdate()->first();

            if ($locked instanceof OfficeSetting) {
                return $locked;
            }

            /** @var OfficeSetting $created */
            $created = OfficeSetting::query()->create(self::DEFAULT_ATTRIBUTES);

            return $created;
        });
    }

    public function getFormatted(): array
    {
        $office = $this->get();

        return [
            'id' => $office->id,
            'name' => $office->name,
            'phone' => $office->phone,
            'provinceName' => $office->province_name,
            'cityName' => $office->city_name,
            'districtName' => $office->district_name,
            'postalCode' => $office->postal_code,
            'fullAddress' => $office->full_address,
            'latitude' => $office->latitude,
            'longitude' => $office->longitude,
            'operatingHours' => $office->operating_hours ?? '',
            'updatedAt' => $office->updated_at?->toIso8601String(),
        ];
    }

    public function update(array $data): OfficeSetting
    {
        return DB::transaction(function () use ($data): OfficeSetting {
            $office = OfficeSetting::query()->orderBy('id')->lockForUpdate()->first();

            $payload = [
                'name' => trim($data['name']),
                'phone' => trim($data['phone']),
                'province_name' => trim($data['province_name']),
                'city_name' => trim($data['city_name']),
                'district_name' => trim($data['district_name']),
                'postal_code' => trim($data['postal_code']),
                'full_address' => trim($data['full_address']),
                'latitude' => round($data['latitude'], 8),
                'longitude' => round($data['longitude'], 8),
                'operating_hours' => $this->nullableTrim($data['operating_hours'] ?? null),
            ];

            if (! $office instanceof OfficeSetting) {
                /** @var OfficeSetting $created */
                $created = OfficeSetting::query()->create($payload);

                return $created;
            }

            $office->fill($payload);
            $office->save();

            return $office->fresh() ?? $office;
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
