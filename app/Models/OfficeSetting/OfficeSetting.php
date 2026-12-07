<?php

namespace App\Models\OfficeSetting;

use App\Policies\OfficeSetting\OfficeSettingPolicy;
use Database\Factories\OfficeSetting\OfficeSettingFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UsePolicy;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $name
 * @property string $phone
 * @property string $province_name
 * @property string $city_name
 * @property string $district_name
 * @property string $postal_code
 * @property string $full_address
 * @property float $latitude
 * @property float $longitude
 * @property string|null $operating_hours
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'name',
    'phone',
    'province_name',
    'city_name',
    'district_name',
    'postal_code',
    'full_address',
    'latitude',
    'longitude',
    'operating_hours',
])]
#[UsePolicy(OfficeSettingPolicy::class)]
class OfficeSetting extends Model
{
    /** @use HasFactory<OfficeSettingFactory> */
    use HasFactory;

    protected static function newFactory(): OfficeSettingFactory
    {
        return OfficeSettingFactory::new();
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'latitude' => 'float',
            'longitude' => 'float',
        ];
    }
}
