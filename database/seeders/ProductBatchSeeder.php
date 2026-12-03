<?php

namespace Database\Seeders;

use App\Models\Product;
use App\Models\User;
use App\Services\StockService;
use Illuminate\Database\Seeder;

class ProductBatchSeeder extends Seeder
{
    public function run(): void
    {
        $user = User::query()->role('administrator')->firstOrFail();
        $product = Product::create(['sku' => 'FOOD-001', 'name' => 'Сок яблочный 1 л', 'unit' => 'шт', 'supplier_price' => 8, 'supplier_currency' => 'TJS', 'exchange_rate' => 1, 'cost_price' => 8, 'sale_price' => 12, 'tracks_expiry' => true]);
        $stock = app(StockService::class);
        foreach ([-3, 0, 5, 20, 90] as $index => $days) {
            $stock->move($product, $user, 'receipt', 10 + $index * 5, 8 + $index, 'Демонстрационная партия', purchaseCurrency: 'TJS', exchangeRate: 1, batchData: ['manufacturer_number' => 'DEMO-'.($index + 1), 'expires_at' => now('Asia/Dushanbe')->addDays($days)->toDateString()]);
        }
        $empty = $stock->move($product, $user, 'receipt', 2, 8, 'Партия без остатка', purchaseCurrency: 'TJS', exchangeRate: 1, batchData: ['expires_at' => now('Asia/Dushanbe')->subDay()->toDateString()]);
        $stock->move($product, $user, 'writeoff', -2, note: 'Демонстрационное списание просрочки', batchId: $empty->product_batch_id);
    }
}
