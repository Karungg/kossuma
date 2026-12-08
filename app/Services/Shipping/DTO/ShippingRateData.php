<?php

namespace App\Services\Shipping\DTO;

readonly class ShippingRateData
{
    public function __construct(
        public string $id,
        public string $provider,
        public string $courierCode,
        public string $serviceCode,
        public string $name,
        public string $courier,
        public string $estimate,
        public int $price,
        public string $description,
        public ?float $distanceKm = null,
        public bool $isSimulated = false,
    ) {}

    /**
     * @return array{
     *     id: string,
     *     provider: string,
     *     courierCode: string,
     *     serviceCode: string,
     *     name: string,
     *     courier: string,
     *     estimate: string,
     *     price: int,
     *     description: string,
     *     distanceKm: float|null,
     *     isSimulated: bool
     * }
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'provider' => $this->provider,
            'courierCode' => $this->courierCode,
            'serviceCode' => $this->serviceCode,
            'name' => $this->name,
            'courier' => $this->courier,
            'estimate' => $this->estimate,
            'price' => $this->price,
            'description' => $this->description,
            'distanceKm' => $this->distanceKm,
            'isSimulated' => $this->isSimulated,
        ];
    }
}
