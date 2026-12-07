<?php

namespace App\Contracts\OfficeSetting;

use App\Models\OfficeSetting\OfficeSetting;

interface OfficeSettingServiceInterface
{
    public function get(): OfficeSetting;

    /**
     * @return array{
     *     id: int,
     *     name: string,
     *     phone: string,
     *     provinceName: string,
     *     cityName: string,
     *     districtName: string,
     *     postalCode: string,
     *     fullAddress: string,
     *     latitude: float,
     *     longitude: float,
     *     operatingHours: string,
     *     updatedAt: string|null
     * }
     */
    public function getFormatted(): array;

    /**
     * @param array{
     *     name: string,
     *     phone: string,
     *     province_name: string,
     *     city_name: string,
     *     district_name: string,
     *     postal_code: string,
     *     full_address: string,
     *     latitude: float,
     *     longitude: float,
     *     operating_hours?: string|null
     * } $data
     */
    public function update(array $data): OfficeSetting;
}
