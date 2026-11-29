<?php

namespace App\Services;

use App\Models\Order;
use App\Models\StockMovement;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class OrderReturnService
{
    public function __construct(private readonly StockService $stock) {}

    /** @param array<int, array{item_id: int, quantity: numeric}> $returns */
    public function handle(Order $order, User $user, array $returns, bool $cancel, string $reason): void
    {
        DB::transaction(function () use ($order, $user, $returns, $cancel, $reason): void {
            $order = Order::query()->lockForUpdate()->findOrFail($order->id);
            if (in_array($order->status, ['cancelled', 'returned'], true)) {
                throw ValidationException::withMessages(['returns' => 'Продажа уже отменена или полностью возвращена.']);
            }
            $items = $order->items()->with('product')->orderBy('product_id')->get();
            if ($cancel) {
                $returns = $items->map(fn ($item): array => ['item_id' => $item->id, 'quantity' => (float) $item->quantity - (float) $item->returned_quantity])->filter(fn (array $row): bool => $row['quantity'] > 0)->all();
            }
            $amount = 0;
            $operationId = (string) Str::uuid();
            foreach ($returns as $row) {
                $item = $items->firstWhere('id', $row['item_id']);
                $quantity = (float) $row['quantity'];
                if (! $item || $quantity <= 0 || round($quantity + (float) $item->returned_quantity, 3) > (float) $item->quantity) {
                    throw ValidationException::withMessages(['returns' => 'Количество возврата превышает доступное или позиция не принадлежит заявке.']);
                }
                $movement = $this->stock->move($item->product, $user, 'return', $quantity, null, ($cancel ? 'Отмена' : 'Возврат').' '.$order->number.': '.$reason, $order->id);
                $movement->update(['return_operation_id' => $operationId, 'order_item_id' => $item->id]);
                $item->returned_quantity = (float) $item->returned_quantity + $quantity;
                $remaining = (float) $item->quantity - (float) $item->returned_quantity;
                $item->line_cost = round($remaining * (float) $item->unit_cost, 2);
                $item->line_total = round($remaining * (float) $item->unit_price, 2);
                $item->save();
                $amount += round($quantity * (float) $item->unit_price, 2);
            }
            $total = max(0, round((float) $order->total_amount - $amount, 2));
            $order->total_amount = $total;
            $order->debt_amount = max(0, $total - (float) $order->paid_amount);
            $order->refund_due = max(0, (float) $order->paid_amount - $total);
            $fullyReturned = $items->every(fn ($item): bool => (float) $item->returned_quantity >= (float) $item->quantity);
            $order->status = $cancel ? 'cancelled' : ($fullyReturned ? 'returned' : 'partially_returned');
            $order->save();
        }, attempts: 3);
    }

    public function reverse(Order $order, User $user, string $operationId, string $reason): void
    {
        DB::transaction(function () use ($order, $user, $operationId, $reason): void {
            $order = Order::query()->lockForUpdate()->findOrFail($order->id);
            $movements = $order->movements()->where('type', 'return')->where('return_operation_id', $operationId)->orderBy('product_id')->lockForUpdate()->get();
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
            $items = $order->items()->with('product')->lockForUpdate()->get()->keyBy('id');
            $amount = 0;
            foreach ($movements as $movement) {
                $item = $items->get($movement->order_item_id);
                $quantity = (float) $movement->quantity_change;
                if (! $item || $quantity <= 0 || (float) $item->returned_quantity < $quantity) {
                    throw ValidationException::withMessages(['return_cancellation' => 'Не удалось восстановить позицию возврата.']);
                }
                $reversal = $this->stock->move($item->product, $user, 'adjustment', -$quantity, null, 'Отмена возврата '.$order->number.': '.$reason, $order->id);
                $reversal->update(['return_operation_id' => $operationId, 'order_item_id' => $item->id, 'reversed_movement_id' => $movement->id]);
                $item->returned_quantity = round((float) $item->returned_quantity - $quantity, 3);
                $remaining = (float) $item->quantity - (float) $item->returned_quantity;
                $item->line_cost = round($remaining * (float) $item->unit_cost, 2);
                $item->line_total = round($remaining * (float) $item->unit_price, 2);
                $item->save();
                $amount += round($quantity * (float) $item->unit_price, 2);
            }
            $total = round((float) $order->total_amount + $amount, 2);
            $order->total_amount = $total;
            $order->debt_amount = max(0, round($total - (float) $order->paid_amount, 2));
            $order->refund_due = max(0, round((float) $order->paid_amount - $total, 2));
            $order->status = $items->contains(fn ($item): bool => (float) $item->returned_quantity > 0) ? 'partially_returned' : 'completed';
            $order->save();
        }, attempts: 3);
    }
}
