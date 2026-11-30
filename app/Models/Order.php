<?php

namespace App\Models;

use Database\Factories\OrderFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Order extends Model
{
    /** @use HasFactory<OrderFactory> */
    use HasFactory;

    use SoftDeletes;

    protected $fillable = ['number', 'client_id', 'created_by', 'status', 'currency', 'total_amount', 'paid_amount', 'debt_amount', 'note'];

    protected function casts(): array
    {
        return ['total_amount' => 'decimal:2', 'paid_amount' => 'decimal:2', 'debt_amount' => 'decimal:2'];
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class)->withTrashed();
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(DebtPayment::class);
    }

    public function canAccessDebt(User $user): bool
    {
        return ($user->can('debts') && ($user->can('orders.all') || $this->created_by === $user->id))
            || ($this->created_by === $user->id && $user->can('debts.pay-own'));
    }

    public function canPayDebt(User $user): bool
    {
        if ($user->hasRole('administrator')) {
            return true;
        }

        return $this->created_by === $user->id
            ? $user->can('debts.pay-own')
            : $user->can('debts') && $user->can('orders.all');
    }

    public function movements(): HasMany
    {
        return $this->hasMany(StockMovement::class);
    }
}
