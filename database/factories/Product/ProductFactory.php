<?php

namespace Database\Factories\Product;

use App\Models\Category\Category;
use App\Models\Product\Product;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

class ProductFactory extends Factory
{
    protected $model = Product::class;

    public function definition(): array
    {
        $name = Str::title(fake()->unique()->words(3, true));
        $price = fake()->numberBetween(15, 65) * 1000;

        return [
            'category_id' => Category::factory(),
            'name' => $name,
            'slug' => Str::slug($name),
            'sku' => strtoupper('KSM-'.fake()->unique()->bothify('###??')),
            'description' => fake()->paragraph(),
            'stock' => fake()->numberBetween(5, 50),
            'price' => $price,
            'original_price' => $price + 5000,
            'unit_label' => '1 Pack (Isi 10)',
            'weight_grams' => 250,
            'length_cm' => 15,
            'width_cm' => 12,
            'height_cm' => 8,
            'is_preorder' => false,
            'preorder_days' => null,
            'is_best_seller' => false,
            'composition' => 'Bahan pangan segar pilihan dengan bumbu rempah alami tanpa pengawet buatan.',
            'cooking_instructions' => [
                'Diamkan di suhu ruang selama 10-15 menit sebelum digoreng atau dimasak.',
                'Masak dengan api sedang hingga matang merata dan berwarna keemasan.',
            ],
            'specifications' => [
                [
                    'title' => 'Daya Simpan',
                    'value' => '3 Bulan Freezer',
                    'description' => 'Simpan pada suhu -18°C dalam kemasan tertutup rapat',
                ],
            ],
            'sold_count' => fake()->numberBetween(10, 500),
            'views_count' => fake()->numberBetween(5, 250),
            'rating_avg' => 4.9,
            'reviews_count' => 3,
            'is_active' => true,
        ];
    }

    public function preorder(int $days = 3): static
    {
        return $this->state(fn (): array => [
            'is_preorder' => true,
            'preorder_days' => $days,
        ]);
    }

    public function bestSeller(): static
    {
        return $this->state(fn (): array => [
            'is_best_seller' => true,
        ]);
    }

    public function inactive(): static
    {
        return $this->state(fn (): array => [
            'is_active' => false,
        ]);
    }
}
