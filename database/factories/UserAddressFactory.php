<?php

namespace Database\Factories;

use App\Models\User;
use App\Models\UserAddress;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<UserAddress>
 */
class UserAddressFactory extends Factory
{
    protected $model = UserAddress::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'label' => fake()->randomElement(['Rumah', 'Kantor', 'Rumah Orang Tua']),
            'recipient_name' => fake()->name(),
            'phone' => '0812'.fake()->numerify('########'),
            'province_name' => 'Jawa Barat',
            'city_name' => 'Kota Bogor',
            'district_name' => fake()->randomElement([
                'Tanah Sareal',
                'Bogor Tengah',
                'Bogor Utara',
                'Bogor Timur',
                'Bogor Selatan',
                'Bogor Barat',
            ]),
            'postal_code' => '161'.fake()->numerify('##'),
            'full_address' => fake()->streetAddress(),
            'courier_notes' => 'Pagar warna putih dekat masjid',
            'latitude' => -6.5971469,
            'longitude' => 106.8060388,
            'is_default' => false,
        ];
    }

    public function default(): static
    {
        return $this->state(fn (): array => [
            'is_default' => true,
        ]);
    }
}
