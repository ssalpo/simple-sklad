<?php

namespace App\Models;

use Database\Factories\OrderItemBatchFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OrderItemBatch extends Model
{
    /** @use HasFactory<OrderItemBatchFactory> */
    use HasFactory;

    protected $fillable = ['order_item_id', 'product_batch_id', 'quantity', 'returned_quantity', 'unit_cost'];

    protected function casts(): array
    {
        return ['quantity' => 'decimal:3', 'returned_quantity' => 'decimal:3', 'unit_cost' => 'decimal:2'];
    }

    public function batch(): BelongsTo
    {
        return $this->belongsTo(ProductBatch::class, 'product_batch_id');
    }

    public function orderItem(): BelongsTo
    {
        return $this->belongsTo(OrderItem::class);
    }
}
