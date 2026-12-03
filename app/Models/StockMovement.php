<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class StockMovement extends Model
{
    use SoftDeletes;

    protected $fillable = ['product_id', 'product_batch_id', 'user_id', 'order_id', 'type', 'quantity_change', 'purchase_unit_cost', 'purchase_currency', 'exchange_rate', 'unit_cost', 'note', 'return_operation_id', 'order_item_id', 'reversed_movement_id'];

    protected function casts(): array
    {
        return ['quantity_change' => 'decimal:3', 'purchase_unit_cost' => 'decimal:2', 'exchange_rate' => 'decimal:4', 'unit_cost' => 'decimal:2'];
    }

    public function batch(): BelongsTo
    {
        return $this->belongsTo(ProductBatch::class, 'product_batch_id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }
}
