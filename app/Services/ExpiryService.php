<?php

namespace App\Services;

use App\Models\ProductBatch;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

class ExpiryService
{
    public const WARNING_DAYS = 30;

    public const CRITICAL_DAYS = 7;

    public function filter(Builder $query, string $status): Builder
    {
        $today = now('Asia/Dushanbe')->startOfDay();

        return match ($status) {
            'expired' => $query->where('expires_at', '<', $today->toDateString()),
            'critical' => $query->whereBetween('expires_at', [$today->toDateString(), $today->copy()->addDays(self::CRITICAL_DAYS)->toDateString()]),
            'soon' => $query->whereBetween('expires_at', [$today->copy()->addDays(self::CRITICAL_DAYS + 1)->toDateString(), $today->copy()->addDays(self::WARNING_DAYS)->toDateString()]),
            'healthy' => $query->where('expires_at', '>', $today->copy()->addDays(self::WARNING_DAYS)->toDateString()),
            'undated' => $query->whereNull('expires_at'),
            'attention' => $query->whereNotNull('expires_at')->where('expires_at', '<=', $today->copy()->addDays(self::WARNING_DAYS)->toDateString()),
            default => $query,
        };
    }

    /** @return array{expired: int, critical: int, soon: int, total: int} */
    public function summary(): array
    {
        $query = ProductBatch::query()->where('stock_quantity', '>', 0);
        $expired = $this->filter(clone $query, 'expired')->count();
        $critical = $this->filter(clone $query, 'critical')->count();
        $soon = $this->filter(clone $query, 'soon')->count();

        return ['expired' => $expired, 'critical' => $critical, 'soon' => $soon, 'total' => $expired + $critical + $soon];
    }

    public function describe(ProductBatch $batch): ProductBatch
    {
        $days = $batch->expires_at === null ? null : (int) now('Asia/Dushanbe')->startOfDay()->diffInDays(CarbonImmutable::parse($batch->expires_at->toDateString(), 'Asia/Dushanbe'), false);
        $status = $days === null ? 'undated' : ($days < 0 ? 'expired' : ($days <= self::CRITICAL_DAYS ? 'critical' : ($days <= self::WARNING_DAYS ? 'soon' : 'healthy')));
        $batch->setAttribute('days_remaining', $days);
        $batch->setAttribute('expiry_status', $status);

        return $batch;
    }
}
