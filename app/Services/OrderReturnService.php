<?php

namespace App\Services;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\StockMovement;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class OrderReturnService
{
    public function __construct(private readonly StockService $stock) {}

    /** @param array<int, array{item_id: int, quantity: numeric, batches?: array<int, array{allocation_id: int, quantity: numeric}>}> $returns */
    public function handle(Order $order, User $user, array $returns, bool $cancel, string $reason): void
    {
        DB::transaction(function () use ($order, $user, $returns, $cancel, $reason): void {
            $order = Order::query()->lockForUpdate()->findOrFail($order->id);
            if (in_array($order->status, ['cancelled', 'returned'], true)) {
                throw ValidationException::withMessages(['returns' => 'Продажа уже отменена или полностью возвращена.']);
            }
            $items = $order->items()->with(['product', 'batchAllocations.batch'])->orderBy('product_id')->lockForUpdate()->get();
            if ($cancel) {
                $returns = $items->map(fn (OrderItem $item): array => ['item_id' => $item->id, 'quantity' => round((float) $item->quantity - (float) $item->returned_quantity, 3)])->filter(fn (array $row): bool => $row['quantity'] > 0)->all();
            }
            $amount = 0;
            $operationId = (string) Str::uuid();
            foreach (collect($returns)->sortBy('item_id') as $row) {
                $item = $items->firstWhere('id', $row['item_id']);
                $quantity = (float) $row['quantity'];
                if (! $item || $quantity <= 0 || round($quantity + (float) $item->returned_quantity, 3) > (float) $item->quantity) {
                    throw ValidationException::withMessages(['returns' => 'Количество возврата превышает доступное или позиция не принадлежит заявке.']);
                }
                $allocations = $item->batchAllocations->filter(fn ($allocation): bool => (float) $allocation->quantity > (float) $allocation->returned_quantity);
                $fullItemReturn = round($quantity, 3) === round((float) $item->quantity - (float) $item->returned_quantity, 3);
                if ($cancel || $fullItemReturn) {
                    $selected = $allocations->map(fn ($allocation): array => ['allocation_id' => $allocation->id, 'quantity' => round((float) $allocation->quantity - (float) $allocation->returned_quantity, 3)])->all();
                } elseif ($allocations->count() === 1) {
                    $selected = [['allocation_id' => $allocations->first()->id, 'quantity' => $quantity]];
                } else {
                    $selected = $row['batches'] ?? [];
                }
                if ($selected === [] || round(collect($selected)->sum('quantity'), 3) !== round($quantity, 3) || collect($selected)->pluck('allocation_id')->duplicates()->isNotEmpty()) {
                    throw ValidationException::withMessages(['returns' => 'Укажите партии и количество возврата для каждой из них. Их сумма должна совпадать с количеством возврата.']);
                }
                foreach ($selected as $selection) {
                    $allocation = $allocations->firstWhere('id', $selection['allocation_id']);
                    $returned = (float) $selection['quantity'];
                    if (! $allocation || $returned <= 0 || round((float) $allocation->returned_quantity + $returned, 3) > (float) $allocation->quantity) {
                        throw ValidationException::withMessages(['returns' => 'Количество возврата превышает проданное из выбранной партии.']);
                    }
                    $movement = $this->stock->move($item->product, $user, 'return', $returned, note: ($cancel ? 'Отмена' : 'Возврат').' '.$order->number.': '.$reason, orderId: $order->id, batchId: $allocation->product_batch_id, orderItemId: $item->id);
                    $movement->update(['return_operation_id' => $operationId]);
                    $allocation->returned_quantity = round((float) $allocation->returned_quantity + $returned, 3);
                    $allocation->save();
                }
                $this->recalculateItem($item);
                $amount += round($quantity * (float) $item->unit_price, 2);
            }
            $this->recalculateOrder($order, $items, -$amount, $cancel);
        }, attempts: 3);
    }

    public function reverse(Order $order, User $user, string $operationId, string $reason): void
    {
        DB::transaction(function () use ($order, $user, $operationId, $reason): void {
            $order = Order::query()->lockForUpdate()->findOrFail($order->id);
            $movements = $order->movements()->where('type', 'return')->where('return_operation_id', $operationId)->orderBy('product_id')->orderBy('id')->lockForUpdate()->get();
            if ($movements->isEmpty()) {
                throw ValidationException::withMessages(['return_cancellation' => 'Возврат не найден.']);
            }
            $today = now('Asia/Dushanbe')->toDateString();
            if ($movements->contains(fn (StockMovement $movement): bool => $movement->created_at->copy()->setTimezone('Asia/Dushanbe')->toDateString() !== $today || $movement->created_at->isFuture())) {
                throw ValidationException::withMessages(['return_cancellation' => 'Срок отмены возврата истёк.']);
            }
            if (StockMovement::query()->whereIn('reversed_movement_id', $movements->modelKeys())->exists()) {
                throw ValidationException::withMessages(['return_cancellation' => 'Этот возврат уже отменён.']);
            }
            $items = $order->items()->with(['product', 'batchAllocations'])->lockForUpdate()->get()->keyBy('id');
            $amount = 0;
            foreach ($movements as $movement) {
                $item = $items->get($movement->order_item_id);
                $allocation = $item?->batchAllocations->firstWhere('product_batch_id', $movement->product_batch_id);
                $quantity = (float) $movement->quantity_change;
                if (! $allocation || $quantity <= 0 || (float) $allocation->returned_quantity < $quantity) {
                    throw ValidationException::withMessages(['return_cancellation' => 'Не удалось восстановить позицию возврата.']);
                }
                $reversal = $this->stock->move($item->product, $user, 'adjustment', -$quantity, note: 'Отмена возврата '.$order->number.': '.$reason, orderId: $order->id, batchId: $movement->product_batch_id, orderItemId: $item->id);
                $reversal->update(['return_operation_id' => $operationId, 'reversed_movement_id' => $movement->id]);
                $allocation->returned_quantity = round((float) $allocation->returned_quantity - $quantity, 3);
                $allocation->save();
                $this->recalculateItem($item);
                $amount += round($quantity * (float) $item->unit_price, 2);
            }
            $this->recalculateOrder($order, $items, $amount);
        }, attempts: 3);
    }

    private function recalculateItem(OrderItem $item): void
    {
        $item->returned_quantity = $item->batchAllocations->sum('returned_quantity');
        $item->line_cost = round($item->batchAllocations->sum(fn ($allocation): float => ((float) $allocation->quantity - (float) $allocation->returned_quantity) * (float) $allocation->unit_cost), 2);
        $item->line_total = round(((float) $item->quantity - (float) $item->returned_quantity) * (float) $item->unit_price, 2);
        $item->save();
    }

    private function recalculateOrder(Order $order, Collection $items, float $amountChange, bool $cancel = false): void
    {
        $total = max(0, round((float) $order->total_amount + $amountChange, 2));
        $order->total_amount = $total;
        $order->debt_amount = max(0, round($total - (float) $order->paid_amount, 2));
        $order->refund_due = max(0, round((float) $order->paid_amount - $total, 2));
        $order->status = $cancel ? 'cancelled' : ($items->every(fn ($item): bool => (float) $item->returned_quantity >= (float) $item->quantity) ? 'returned' : ($items->contains(fn ($item): bool => (float) $item->returned_quantity > 0) ? 'partially_returned' : 'completed'));
        $order->save();
    }
}
