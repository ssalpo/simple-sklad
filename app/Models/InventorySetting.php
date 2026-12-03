<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class InventorySetting extends Model
{
    protected $fillable = ['block_expired_sales'];

    protected function casts(): array
    {
        return ['block_expired_sales' => 'boolean'];
    }

    public static function blocksExpiredSales(): bool
    {
        return (bool) (static::query()->whereKey(1)->value('block_expired_sales') ?? true);
    }
}
