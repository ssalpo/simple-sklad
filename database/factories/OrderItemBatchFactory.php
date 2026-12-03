<?php

namespace Database\Factories;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderItemBatch;
use App\Models\Product;
use App\Models\ProductBatch;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<OrderItemBatch> */
class OrderItemBatchFactory extends Factory
{
    public function definition(): array
    {
        return ['order_item_id' => fn (): int => OrderItem::query()->create(['order_id' => Order::factory()->create()->id, 'product_id' => Product::factory()->create()->id, 'quantity' => 1, 'unit_price' => 20, 'unit_cost' => 10, 'line_total' => 20, 'line_cost' => 10])->id, 'product_batch_id' => fn (array $attributes): int => ProductBatch::factory()->create(['product_id' => OrderItem::query()->findOrFail($attributes['order_item_id'])->product_id])->id, 'quantity' => 1, 'returned_quantity' => 0, 'unit_cost' => 10];
    }
}
