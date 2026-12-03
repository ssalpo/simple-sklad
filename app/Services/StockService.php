<?php

namespace App\Services;

use App\Models\Product;
use App\Models\StockMovement;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class StockService
{
    /** @param array{generate_manufacturer_number?: bool, manufacturer_number?: ?string, received_at?: ?string, manufactured_at?: ?string, expires_at?: ?string} $batchData */
    public function move(Product $product, User $user, string $type, float $quantityChange, ?float $purchaseUnitCost = null, ?string $note = null, ?int $orderId = null, ?string $purchaseCurrency = null, ?float $exchangeRate = null, ?int $batchId = null, array $batchData = [], ?int $orderItemId = null): StockMovement
    {
        return DB::transaction(function () use ($product, $user, $type, $quantityChange, $purchaseUnitCost, $note, $orderId, $purchaseCurrency, $exchangeRate, $batchId, $batchData, $orderItemId): StockMovement {
            $product = Product::query()->lockForUpdate()->findOrFail($product->id);
            if (! $product->is_active && ! ($type === 'return' && $orderId !== null) && ! (in_array($type, ['adjustment', 'writeoff'], true) && $quantityChange < 0)) {
                throw ValidationException::withMessages(['product_id' => 'Архивный товар недоступен для этой операции.']);
            }
            if (! in_array($type, ['receipt', 'return', 'adjustment', 'order', 'writeoff'], true) || ! is_finite($quantityChange) || $quantityChange === 0.0 || abs($quantityChange - round($quantityChange, 3)) > 0.0000001 || ($type === 'receipt' && $quantityChange < 0) || ($type === 'return' && $quantityChange < 0) || (in_array($type, ['order', 'writeoff'], true) && $quantityChange > 0)) {
                throw ValidationException::withMessages(['quantity_change' => 'Некорректное количество для этой операции.']);
            }
            if ($type === 'receipt') {
                if ($product->tracks_expiry && empty($batchData['expires_at'])) {
                    throw ValidationException::withMessages(['expires_at' => 'Укажите срок годности партии.']);
                }
                $currency = $purchaseCurrency ?? 'TJS';
                $rate = $exchangeRate ?? 1;
                $price = $purchaseUnitCost ?? (float) $product->cost_price;
                $batch = $product->batches()->create([
                    'number' => 'B-'.Str::uuid(),
                    'manufacturer_number' => $batchData['manufacturer_number'] ?? null,
                    'received_at' => $batchData['received_at'] ?? now('Asia/Dushanbe')->toDateString(),
                    'manufactured_at' => $batchData['manufactured_at'] ?? null,
                    'expires_at' => $batchData['expires_at'] ?? null,
                    'stock_quantity' => 0,
                    'purchase_unit_cost' => $price,
                    'purchase_currency' => $currency,
                    'exchange_rate' => $rate,
                    'unit_cost' => round($price * $rate, 2),
                    'note' => $note,
                ]);
            } else {
                $batches = $product->batches()->when($batchId !== null, fn ($query) => $query->whereKey($batchId))->orderBy('id')->lockForUpdate()->get();
                if ($batches->count() !== 1) {
                    throw ValidationException::withMessages(['product_batch_id' => 'Выберите партию этого товара.']);
                }
                $batch = $batches->sole();
            }
            $remaining = round((float) $batch->stock_quantity + $quantityChange, 3);
            if ($remaining < 0 || round((float) $product->stock_quantity + $quantityChange, 3) < 0) {
                throw ValidationException::withMessages(['items' => 'Недостаточно товара в выбранной партии.']);
            }
            $updates = ['stock_quantity' => $remaining];
            if ($type === 'receipt' && filter_var($batchData['generate_manufacturer_number'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
                $updates['manufacturer_number'] = sprintf('LOT-%06d', $batch->id);
            }
            $batch->update($updates);
            $product->stock_quantity = round((float) $product->stock_quantity + $quantityChange, 3);
            $product->save();
            $movement = StockMovement::create([
                'product_id' => $product->id, 'product_batch_id' => $batch->id, 'user_id' => $user->id,
                'order_id' => $orderId, 'order_item_id' => $orderItemId, 'type' => $type,
                'quantity_change' => $quantityChange, 'purchase_unit_cost' => $batch->purchase_unit_cost,
                'purchase_currency' => $batch->purchase_currency, 'exchange_rate' => $batch->exchange_rate,
                'unit_cost' => $batch->unit_cost, 'note' => $note,
            ]);
            activity('inventory')->causedBy($user)->performedOn($movement)->withProperties(['type' => $type, 'product_batch_id' => $batch->id, 'quantity_change' => $quantityChange, 'manufacturer_number_generated' => $type === 'receipt' && filter_var($batchData['generate_manufacturer_number'] ?? false, FILTER_VALIDATE_BOOLEAN), 'manufacturer_number' => $batch->manufacturer_number, 'result' => 'success'])->log('stock.moved');

            return $movement;
        }, attempts: 3);
    }
}
