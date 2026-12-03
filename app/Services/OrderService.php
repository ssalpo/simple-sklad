<?php

namespace App\Services;

use App\Models\InventorySetting;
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
            $blockExpired = InventorySetting::query()->whereKey(1)->sharedLock()->sole()->block_expired_sales;
            $total = round(collect($items)->sum(fn (array $item): float => (float) $item['quantity'] * (float) $item['unit_price']), 2);
            $paid = (float) ($data['paid_amount'] ?? 0);
            $order = Order::create(['number' => 'Z-'.now()->format('YmdHis').'-'.random_int(100, 999), 'client_id' => $data['client_id'], 'created_by' => $user->id, 'currency' => 'TJS', 'total_amount' => $total, 'paid_amount' => $paid, 'debt_amount' => $total - $paid, 'note' => $data['note'] ?? null]);
            $expiredBatches = [];
            foreach (collect($items)->sortBy('product_id') as $item) {
                $product = Product::query()->lockForUpdate()->findOrFail($item['product_id']);
                if (! $product->is_active) {
                    throw ValidationException::withMessages(['items' => 'Архивный товар недоступен для продажи.']);
                }
                $quantity = (float) $item['quantity'];
                if ($quantity <= 0 || abs($quantity - round($quantity, 3)) > 0.0000001) {
                    throw ValidationException::withMessages(['items' => 'Количество должно быть положительным, не более трёх знаков после запятой.']);
                }
                $batches = $product->batches()->sellable($blockExpired)->fefo()->lockForUpdate()->get();
                if (round((float) $batches->sum('stock_quantity'), 3) < $quantity) {
                    throw ValidationException::withMessages(['items' => 'Недостаточно доступного для продажи товара «'.$product->name.'». Проверьте остатки и сроки партий.']);
                }
                $orderItem = $order->items()->create(['product_id' => $product->id, 'quantity' => $quantity, 'unit_price' => $item['unit_price'], 'unit_cost' => 0, 'line_total' => round($quantity * (float) $item['unit_price'], 2), 'line_cost' => 0]);
                $remaining = $quantity;
                $cost = 0;
                foreach ($batches as $batch) {
                    if ($remaining <= 0) {
                        break;
                    }
                    $taken = min($remaining, (float) $batch->stock_quantity);
                    if ($batch->isExpired()) {
                        if (! filter_var($data['expired_sale_confirmed'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
                            throw ValidationException::withMessages(['expired_sale_confirmed' => 'Продажа включает просроченную партию. Подтвердите продажу просроченного товара.']);
                        }
                        $expiredBatches[] = $batch->id;
                    }
                    $orderItem->batchAllocations()->create(['product_batch_id' => $batch->id, 'quantity' => $taken, 'unit_cost' => $batch->unit_cost]);
                    $this->stock->move($product, $user, 'order', -$taken, note: 'Выдача по заявке '.$order->number, orderId: $order->id, batchId: $batch->id, orderItemId: $orderItem->id);
                    $cost += $taken * (float) $batch->unit_cost;
                    $remaining = round($remaining - $taken, 3);
                }
                $orderItem->update(['unit_cost' => round($cost / $quantity, 2), 'line_cost' => round($cost, 2)]);
            }
            if ($expiredBatches !== []) {
                activity('inventory')->causedBy($user)->performedOn($order)->withProperties(['batch_ids' => $expiredBatches, 'confirmed' => true, 'result' => 'success'])->log('order.expired_stock_sold');
            }

            return $order;
        }, attempts: 3);
    }
}
