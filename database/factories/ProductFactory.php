<?php

namespace Database\Factories;

use App\Models\Product;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Product>
 */
class ProductFactory extends Factory
{
    public function configure(): static
    {
        return $this->afterCreating(function (Product $product): void {
            if ((float) $product->stock_quantity > 0) {
                $product->batches()->create([
                    'number' => 'B-'.Str::uuid(),
                    'received_at' => now('Asia/Dushanbe')->toDateString(),
                    'stock_quantity' => $product->stock_quantity,
                    'purchase_unit_cost' => $product->cost_price,
                    'purchase_currency' => 'TJS',
                    'exchange_rate' => 1,
                    'unit_cost' => $product->cost_price,
                    'expires_at' => $product->tracks_expiry ? now('Asia/Dushanbe')->addYear()->toDateString() : null,
                ]);
            }
        });
    }

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $supplierPrice = fake()->randomFloat(2, 5, 120);
        $exchangeRate = fake()->randomFloat(2, 9, 12);

        return ['sku' => 'SKU-'.fake()->unique()->numerify('#####'), 'name' => fake()->words(3, true), 'unit' => 'шт', 'supplier_price' => $supplierPrice, 'supplier_currency' => 'USD', 'exchange_rate' => $exchangeRate, 'cost_price' => $supplierPrice * $exchangeRate, 'sale_price' => $supplierPrice * $exchangeRate * 1.25, 'is_active' => true];
    }
}
