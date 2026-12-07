<?php

namespace App\Contracts\Location;

interface GeocodingServiceInterface
{
    /**
     * @return list<array{
     *     displayName: string,
     *     latitude: float,
     *     longitude: float,
     *     provinceName: string,
     *     cityName: string,
     *     districtName: string,
     *     postalCode: string,
     *     fullAddress: string
     * }>
     */
    public function search(string $query): array;

    /**
     * @return array{
     *     displayName: string,
     *     latitude: float,
     *     longitude: float,
     *     provinceName: string,
     *     cityName: string,
     *     districtName: string,
     *     postalCode: string,
     *     fullAddress: string
     * }|null
     */
    public function reverse(float $latitude, float $longitude): ?array;

    /**
     * @return array{
     *     displayName: string,
     *     latitude: float,
     *     longitude: float,
     *     provinceName: string,
     *     cityName: string,
     *     districtName: string,
     *     postalCode: string,
     *     fullAddress: string
     * }|null
     */
    public function resolveMapLink(string $url): ?array;
}
