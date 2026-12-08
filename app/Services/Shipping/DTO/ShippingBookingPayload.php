<?php

namespace App\Services\Shipping\DTO;

readonly class ShippingBookingPayload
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
     *     courierNote: string,
     *     latitude: float,
     *     longitude: float
     * }  $destination
     * @param  list<array{name: string, quantity: int, price: int, weightGrams: int}>  $items
     */
    public function __construct(
        public int $orderId,
        public string $orderNumber,
        public string $courierCode,
        public string $serviceCode,
        public array $origin,
        public array $destination,
        public int $weightGrams,
        public int $lengthCm,
        public int $widthCm,
        public int $heightCm,
        public int $itemValue,
        public bool $isCod,
        public int $codAmount,
        public array $items,
    ) {}
}
