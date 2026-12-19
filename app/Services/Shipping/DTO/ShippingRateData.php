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

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): ?self
    {
        if (
            ! is_string($data['id'] ?? null)
            || ! is_string($data['provider'] ?? null)
            || ! is_string($data['courierCode'] ?? null)
            || ! is_string($data['serviceCode'] ?? null)
            || ! is_string($data['name'] ?? null)
            || ! is_string($data['courier'] ?? null)
            || ! is_string($data['estimate'] ?? null)
            || ! is_int($data['price'] ?? null)
            || ! is_string($data['description'] ?? null)
        ) {
            return null;
        }

        return new self(
            id: $data['id'],
            provider: $data['provider'],
            courierCode: $data['courierCode'],
            serviceCode: $data['serviceCode'],
            name: $data['name'],
            courier: $data['courier'],
            estimate: $data['estimate'],
            price: $data['price'],
            description: $data['description'],
            distanceKm: is_numeric($data['distanceKm'] ?? null) ? (float) $data['distanceKm'] : null,
            isSimulated: (bool) ($data['isSimulated'] ?? false),
        );
    }
}
