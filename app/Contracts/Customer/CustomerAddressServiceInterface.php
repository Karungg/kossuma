<?php

namespace App\Contracts\Customer;

use App\Models\User;
use App\Models\UserAddress;

interface CustomerAddressServiceInterface
{
    /**
     * @return list<array<string, mixed>>
     */
    public function listFormattedForUser(User $user): array;

    /**
     * @param array{
     *     label: string,
     *     recipient_name: string,
     *     phone: string,
     *     province_name: string,
     *     city_name: string,
     *     district_name: string,
     *     postal_code: string,
     *     full_address: string,
     *     courier_notes?: string|null,
     *     latitude: float,
     *     longitude: float,
     *     is_default?: bool
     * } $data
     */
    public function create(User $user, array $data): UserAddress;

    /**
     * @param array{
     *     label: string,
     *     recipient_name: string,
     *     phone: string,
     *     province_name: string,
     *     city_name: string,
     *     district_name: string,
     *     postal_code: string,
     *     full_address: string,
     *     courier_notes?: string|null,
     *     latitude: float,
     *     longitude: float,
     *     is_default?: bool
     * } $data
     */
    public function update(User $user, UserAddress $address, array $data): UserAddress;

    public function setDefault(User $user, UserAddress $address): UserAddress;

    public function delete(User $user, UserAddress $address): void;
}
