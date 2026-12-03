<?php

namespace Database\Factories;

use App\Models\Product;
use App\Models\ProductBatch;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<ProductBatch> */
class ProductBatchFactory extends Factory
{
    public function definition(): array
    {
        return ['product_id' => Product::factory(), 'number' => 'B-'.Str::uuid(), 'received_at' => now('Asia/Dushanbe')->toDateString(), 'stock_quantity' => 0, 'purchase_unit_cost' => 10, 'purchase_currency' => 'TJS', 'exchange_rate' => 1, 'unit_cost' => 10];
    }

    public function configure(): static
    {
        return $this->afterCreating(function (ProductBatch $batch): void {
            $batch->product()->increment('stock_quantity', $batch->stock_quantity);
        });
    }

    public function expiringIn(int $days): static
    {
        return $this->state(fn (): array => ['expires_at' => now('Asia/Dushanbe')->addDays($days)->toDateString()]);
    }
}
