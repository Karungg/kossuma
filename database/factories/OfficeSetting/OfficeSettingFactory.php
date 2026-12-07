<?php

namespace Database\Factories\OfficeSetting;

use App\Models\OfficeSetting\OfficeSetting;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<OfficeSetting>
 */
class OfficeSettingFactory extends Factory
{
    protected $model = OfficeSetting::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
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
    }
}
