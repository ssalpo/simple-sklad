<?php

namespace App\Services;

use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class OrderService
{
    public function __construct(private readonly StockService $stock) {}

    /** @param array<int, array{product_id: int, quantity: numeric, unit_price: numeric}> $items */
    public function create(User $user, array $data, array $items): Order
    {
        return DB::transaction(function () use ($user, $data, $items): Order {
            $total = collect($items)->sum(fn (array $item): float => (float) $item['quantity'] * (float) $item['unit_price']);
            $paid = (float) ($data['paid_amount'] ?? 0);
            $order = Order::create(['number' => 'Z-'.now()->format('YmdHis').'-'.random_int(100, 999), 'client_id' => $data['client_id'], 'created_by' => $user->id, 'currency' => 'TJS', 'total_amount' => $total, 'paid_amount' => $paid, 'debt_amount' => $total - $paid, 'note' => $data['note'] ?? null]);
            foreach ($items as $item) {
                $product = Product::query()->lockForUpdate()->findOrFail($item['product_id']);
                if (! $product->is_active) {
                    throw ValidationException::withMessages(['items' => 'Архивный товар недоступен для продажи.']);
                }
                $quantity = (float) $item['quantity'];
                $order->items()->create(['product_id' => $product->id, 'quantity' => $quantity, 'unit_price' => $item['unit_price'], 'unit_cost' => $product->cost_price, 'line_total' => $quantity * (float) $item['unit_price'], 'line_cost' => $quantity * (float) $product->cost_price]);
                $this->stock->move($product, $user, 'order', -$quantity, null, 'Выдача по заявке '.$order->number, $order->id);
            }

            return $order;
        }, attempts: 3);
    }
}
