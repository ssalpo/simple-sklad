<?php

namespace App\Models;

use Database\Factories\ProductFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Product extends Model
{
    /** @use HasFactory<ProductFactory> */
    use HasFactory;

    use SoftDeletes;

    protected $fillable = ['sku', 'barcode', 'name', 'unit', 'supplier_price', 'supplier_currency', 'exchange_rate', 'cost_price', 'sale_price', 'is_active', 'tracks_expiry'];

    protected function casts(): array
    {
        return ['supplier_price' => 'decimal:2', 'exchange_rate' => 'decimal:4', 'cost_price' => 'decimal:2', 'sale_price' => 'decimal:2', 'stock_quantity' => 'decimal:3', 'is_active' => 'boolean', 'tracks_expiry' => 'boolean'];
    }

    public function batches(): HasMany
    {
        return $this->hasMany(ProductBatch::class);
    }

    public function movements(): HasMany
    {
        return $this->hasMany(StockMovement::class);
    }

    public function orderItems(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }
}
