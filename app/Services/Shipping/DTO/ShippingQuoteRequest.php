<?php

namespace App\Services\Shipping\DTO;

readonly class ShippingQuoteRequest
{
    /**
     * @param  array{
     *     name: string,
     *     phone: string,
     *     provinceName: string,
     *     cityName: string,
     *     districtName: string,
     *     postalCode: string,
     *     fullAddress: string,
     *     latitude: float,
     *     longitude: float
     * }  $origin
     * @param  array{
     *     name: string,
     *     phone: string,
     *     provinceName: string,
     *     cityName: string,
     *     districtName: string,
     *     postalCode: string,
     *     fullAddress: string,
     *     latitude: float,
     *     longitude: float
     * }  $destination
     */
    public function __construct(
        public array $origin,
        public array $destination,
        public int $totalWeightGrams,
        public int $volumetricWeightGrams,
        public int $chargeableWeightGrams,
        public int $lengthCm,
        public int $widthCm,
        public int $heightCm,
        public int $itemValue,
        public float $distanceKm,
    ) {}
}
