<?php

namespace App\Services;

use App\Models\Product;
use App\Models\StockMovement;
use App\Models\User;
use Illuminate\Validation\ValidationException;

class StockService
{
    public function move(Product $product, User $user, string $type, float $quantityChange, ?float $purchaseUnitCost = null, ?string $note = null, ?int $orderId = null, ?string $purchaseCurrency = null, ?float $exchangeRate = null): StockMovement
    {
        $product = Product::query()->lockForUpdate()->findOrFail($product->id);

        if (! $product->is_active && ! ($type === 'return' && $orderId !== null) && ! ($type === 'adjustment' && $quantityChange < 0)) {
            throw ValidationException::withMessages(['product_id' => 'Архивный товар недоступен для этой операции.']);
        }

        if ((float) $product->stock_quantity + $quantityChange < 0) {
            throw ValidationException::withMessages(['items' => 'Недостаточно товара на складе.']);
        }

        $product->increment('stock_quantity', $quantityChange);

        return StockMovement::create(['product_id' => $product->id, 'user_id' => $user->id, 'order_id' => $orderId, 'type' => $type, 'quantity_change' => $quantityChange, 'purchase_unit_cost' => $purchaseUnitCost, 'purchase_currency' => $purchaseUnitCost !== null ? ($purchaseCurrency ?? 'TJS') : null, 'exchange_rate' => $exchangeRate, 'unit_cost' => $purchaseUnitCost !== null && $exchangeRate !== null ? round($purchaseUnitCost * $exchangeRate, 2) : null, 'note' => $note]);
    }
}
