<?php

namespace Database\Factories;

use App\Models\Product;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Product>
 */
class ProductFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $supplierPrice = fake()->randomFloat(2, 5, 120);
        $exchangeRate = fake()->randomFloat(2, 9, 12);

        return ['sku' => 'SKU-'.fake()->unique()->numerify('#####'), 'name' => fake()->words(3, true), 'unit' => 'шт', 'supplier_price' => $supplierPrice, 'exchange_rate' => $exchangeRate, 'cost_price' => $supplierPrice * $exchangeRate, 'sale_price' => $supplierPrice * $exchangeRate * 1.25, 'is_active' => true];
    }
}
