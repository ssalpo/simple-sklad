<?php

namespace App\Models;

use Database\Factories\ProductBatchFactory;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ProductBatch extends Model
{
    /** @use HasFactory<ProductBatchFactory> */
    use HasFactory;

    protected $appends = ['display_number'];

    protected $fillable = ['product_id', 'number', 'manufacturer_number', 'received_at', 'manufactured_at', 'expires_at', 'stock_quantity', 'purchase_unit_cost', 'purchase_currency', 'exchange_rate', 'unit_cost', 'note'];

    protected function casts(): array
    {
        return ['received_at' => 'date:Y-m-d', 'manufactured_at' => 'date:Y-m-d', 'expires_at' => 'date:Y-m-d', 'stock_quantity' => 'decimal:3', 'purchase_unit_cost' => 'decimal:2', 'exchange_rate' => 'decimal:4', 'unit_cost' => 'decimal:2'];
    }

    protected function displayNumber(): Attribute
    {
        return Attribute::make(get: fn (): string => sprintf('B-%06d', $this->getKey()));
    }

    #[Scope]
    protected function matchingNumber(Builder $query, string $search): Builder
    {
        $hasDisplayNumber = preg_match('/^B-([0-9]+)$/i', $search, $matches) === 1;

        return $query->where(fn (Builder $query): Builder => $query->where('number', 'like', "%{$search}%")
            ->when($hasDisplayNumber, fn (Builder $query): Builder => $query->orWhereKey($matches[1])));
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }

    public function movements(): HasMany
    {
        return $this->hasMany(StockMovement::class);
    }

    #[Scope]
    protected function sellable(Builder $query, bool $blockExpired): Builder
    {
        return $query->where('stock_quantity', '>', 0)->when($blockExpired, fn (Builder $query): Builder => $query->where(fn (Builder $query): Builder => $query->whereNull('expires_at')->orWhere('expires_at', '>=', now('Asia/Dushanbe')->toDateString())));
    }

    #[Scope]
    protected function fefo(Builder $query): Builder
    {
        return $query->orderByRaw('expires_at IS NULL')->orderBy('expires_at')->orderBy('received_at')->orderBy('id');
    }

    public function isExpired(): bool
    {
        return $this->expires_at !== null && $this->expires_at->toDateString() < now('Asia/Dushanbe')->toDateString();
    }
}
