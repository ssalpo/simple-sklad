<?php

namespace Database\Seeders;

use App\Models\Client;
use App\Models\DebtPayment;
use App\Models\Product;
use App\Models\User;
use App\Services\OrderService;
use App\Services\StockService;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $this->call(PermissionSeeder::class);
        $administrator = User::factory()->create(['name' => 'Администратор', 'email' => 'admin@sklad.local', 'password' => 'password']);
        $administrator->assignRole('administrator');
        $manager = User::factory()->create(['name' => 'Менеджер продаж', 'email' => 'manager@sklad.local', 'password' => 'password']);
        $manager->assignRole('manager');
        $warehouse = User::factory()->create(['name' => 'Кладовщик', 'email' => 'warehouse@sklad.local', 'password' => 'password']);
        $warehouse->assignRole('warehouse');
        $seller = User::factory()->create(['name' => 'Заявщик', 'email' => 'seller@sklad.local', 'password' => 'password']);
        $seller->assignRole('applicant');

        $clients = collect([
            ['name' => 'ООО «Сомон Трейд»', 'phone' => '+992 90 555 10 10'],
            ['name' => 'Магазин «Навруз»', 'phone' => '+992 93 777 22 11'],
            ['name' => 'ИП Раҳмонзода', 'phone' => '+992 98 222 44 55'],
        ])->map(fn (array $client): Client => Client::create($client));

        $products = collect([
            ['sku' => 'EL-001', 'name' => 'Светодиодная лампа 12W', 'supplier_price' => 1.45, 'exchange_rate' => 10.85, 'sale_price' => 22],
            ['sku' => 'EL-002', 'name' => 'Удлинитель 5 метров', 'supplier_price' => 4.80, 'exchange_rate' => 10.85, 'sale_price' => 72],
            ['sku' => 'EL-003', 'name' => 'Выключатель двойной', 'supplier_price' => 1.20, 'exchange_rate' => 10.85, 'sale_price' => 20],
            ['sku' => 'EL-004', 'name' => 'Розетка внутренняя', 'supplier_price' => 0.95, 'exchange_rate' => 10.85, 'sale_price' => 16],
            ['sku' => 'EL-005', 'name' => 'Кабель ВВГ 3×2.5, метр', 'supplier_price' => 0.72, 'exchange_rate' => 10.85, 'sale_price' => 13],
        ])->map(function (array $product): Product {
            $product['unit'] = 'шт';
            $product['supplier_currency'] = 'USD';
            $product['cost_price'] = $product['supplier_price'] * $product['exchange_rate'];

            return Product::create($product);
        });

        DB::transaction(function () use ($products, $administrator): void {
            $stock = app(StockService::class);
            foreach ($products as $index => $product) {
                $stock->move($product, $administrator, 'receipt', 50 + ($index * 10), (float) $product->supplier_price, 'Стартовый приход', purchaseCurrency: $product->supplier_currency, exchangeRate: (float) $product->exchange_rate);
            }
        });

        $this->call(ProductBatchSeeder::class);

        $orders = app(OrderService::class);
        $first = $orders->create($seller, ['client_id' => $clients[0]->id, 'paid_amount' => 200, 'note' => 'Тестовая продажа с долгом'], [['product_id' => $products[0]->id, 'quantity' => 10, 'unit_price' => $products[0]->sale_price], ['product_id' => $products[1]->id, 'quantity' => 3, 'unit_price' => $products[1]->sale_price]]);
        $orders->create($seller, ['client_id' => $clients[1]->id, 'paid_amount' => 180, 'note' => 'Полностью оплаченная заявка'], [['product_id' => $products[2]->id, 'quantity' => 5, 'unit_price' => $products[2]->sale_price], ['product_id' => $products[3]->id, 'quantity' => 5, 'unit_price' => $products[3]->sale_price]]);

        DebtPayment::create(['order_id' => $first->id, 'client_id' => $first->client_id, 'received_by' => $administrator->id, 'amount' => 50, 'currency' => 'TJS', 'paid_at' => now()->subDay(), 'note' => 'Частичное погашение']);
        $first->increment('paid_amount', 50);
        $first->decrement('debt_amount', 50);
    }
}
