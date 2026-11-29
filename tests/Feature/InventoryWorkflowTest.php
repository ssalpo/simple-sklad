<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Order;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\User;
use App\Services\StockService;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class InventoryWorkflowTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_stock_receipt_saves_purchase_currency_and_local_cost(): void
    {
        $user = User::factory()->withAccess('administrator')->create(['is_active' => true]);
        $product = Product::factory()->create();
        $data = ['product_id' => $product->id, 'type' => 'receipt', 'quantity_change' => 2, 'purchase_unit_cost' => 10, 'purchase_currency' => 'CNY', 'exchange_rate' => 1.5];

        $this->actingAs($user)->post(route('stock-movements.store'), $data)->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('stock_movements', ['product_id' => $product->id, 'purchase_unit_cost' => 10, 'purchase_currency' => 'CNY', 'exchange_rate' => 1.5, 'unit_cost' => 15]);

        $data['purchase_currency'] = 'TJS';
        $this->post(route('stock-movements.store'), $data)->assertSessionHasErrors('exchange_rate');
        $data['purchase_currency'] = 'EUR';
        $this->post(route('stock-movements.store'), $data)->assertSessionHasErrors('purchase_currency');
        $this->assertDatabaseCount('stock_movements', 1);
    }

    public function test_sale_with_multiple_items_creates_order_debt_and_stock_movements(): void
    {
        $user = User::factory()->withAccess('administrator', [])->create(['is_active' => true]);
        $client = Client::factory()->create();
        $first = Product::factory()->create(['cost_price' => 10, 'stock_quantity' => 20]);
        $second = Product::factory()->create(['cost_price' => 5, 'stock_quantity' => 10]);

        $this->actingAs($user)->from('/orders')->post('/orders', [
            'client_id' => $client->id,
            'paid_amount' => 30,
            'items' => [
                ['product_id' => $first->id, 'quantity' => 2, 'unit_price' => 25],
                ['product_id' => $second->id, 'quantity' => 3, 'unit_price' => 10],
            ],
        ])->assertRedirect('/orders')->assertSessionHasNoErrors();

        $order = Order::query()->sole();
        $this->assertSame('80.00', $order->total_amount);
        $this->assertSame('50.00', $order->debt_amount);
        $this->assertSame('18.000', $first->fresh()->stock_quantity);
        $this->assertSame('7.000', $second->fresh()->stock_quantity);
        $this->assertDatabaseCount('order_items', 2);
        $this->assertDatabaseCount('stock_movements', 2);
    }

    public function test_inventory_page_requires_authentication(): void
    {
        $response = $this->get('/products');

        $response->assertRedirect(route('login'));
    }

    public function test_stock_movement_updates_balance_and_records_history(): void
    {
        $user = User::factory()->withAccess('administrator', [])->create(['is_active' => true]);
        $product = Product::create([
            'sku' => 'SKU-001',
            'name' => 'Тестовый товар',
            'unit' => 'шт',
            'purchase_price_usd' => 12.50,
            'sale_price' => 150,
            'sale_currency' => 'TJS',
        ]);

        app(StockService::class)->move($product, $user, 'receipt', 7, 12.50, 'Первичный приход');

        $this->assertDatabaseHas('stock_movements', [
            'product_id' => $product->id,
            'user_id' => $user->id,
            'type' => 'receipt',
            'quantity_change' => 7,
        ]);
        $this->assertSame('7.000', $product->fresh()->stock_quantity);
    }

    public function test_stock_movement_rejects_negative_balance(): void
    {
        $user = User::factory()->withAccess('administrator', [])->create(['is_active' => true]);
        $product = Product::create([
            'sku' => 'SKU-002', 'name' => 'Товар без остатка', 'unit' => 'шт',
            'purchase_price_usd' => 1, 'sale_price' => 10, 'sale_currency' => 'TJS',
        ]);

        $this->expectException(ValidationException::class);

        app(StockService::class)->move($product, $user, 'order', -1);
    }

    public function test_stock_history_filters_by_barcode_type_and_date_and_paginates(): void
    {
        $user = User::factory()->withAccess('administrator', [])->create(['is_active' => true]);
        $product = Product::factory()->create(['barcode' => '123456789']);
        $other = Product::factory()->create();
        $this->travelTo(now()->setDate(2026, 5, 10));
        for ($index = 0; $index < 21; $index++) {
            StockMovement::create(['product_id' => $product->id, 'user_id' => $user->id, 'type' => 'receipt', 'quantity_change' => 1, 'created_at' => '2026-05-10 12:00:00']);
        }
        StockMovement::create(['product_id' => $other->id, 'user_id' => $user->id, 'type' => 'receipt', 'quantity_change' => 1, 'created_at' => '2026-05-10 12:00:00']);
        StockMovement::create(['product_id' => $product->id, 'user_id' => $user->id, 'type' => 'adjustment', 'quantity_change' => 1, 'created_at' => '2026-05-10 12:00:00']);
        $this->travelTo(now()->setDate(2026, 4, 10));
        StockMovement::create(['product_id' => $product->id, 'user_id' => $user->id, 'type' => 'receipt', 'quantity_change' => 1]);

        $this->actingAs($user)->get('/stock-movements?search=123456789&type=receipt&from=2026-05-01&to=2026-05-31&page=2')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Stock/Index')->where('movements.total', 21)->where('movements.current_page', 2)->has('movements.data', 1));
    }

    public function test_stock_movement_form_is_available(): void
    {
        $user = User::factory()->withAccess('administrator', [])->create(['is_active' => true]);
        $product = Product::factory()->create(['barcode' => '123456789']);

        $this->actingAs($user)->get('/stock-movements/create')->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Stock/Create')->where('products.0.barcode', $product->barcode));
    }

    public function test_movement_details_show_order_product_reason_and_audit_the_view(): void
    {
        $user = User::factory()->withAccess('administrator')->create(['is_active' => true]);
        $order = Order::factory()->create(['created_by' => $user->id, 'number' => 'Z-123']);
        $product = Product::factory()->create(['name' => 'Товар', 'sku' => 'SKU-123']);
        $movement = StockMovement::create(['product_id' => $product->id, 'user_id' => $user->id, 'order_id' => $order->id, 'type' => 'return', 'quantity_change' => 2, 'note' => 'Причина возврата']);

        $this->actingAs($user)->get(route('stock-movements.show', $movement))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Stock/Show')->where('movement.product.sku', 'SKU-123')->where('movement.note', 'Причина возврата')->where('movement.user.id', $user->id)->where('order.number', 'Z-123')->where('order.can_view', true));

        $this->assertDatabaseHas('activity_log', ['subject_type' => StockMovement::class, 'subject_id' => $movement->id, 'description' => 'stock-movements.show']);
    }

    public function test_movement_details_respect_stock_access_and_order_access(): void
    {
        $user = User::factory()->withAccess('applicant', ['stock'])->create(['is_active' => true]);
        $order = Order::factory()->create();
        $movement = StockMovement::create(['product_id' => Product::factory()->create()->id, 'user_id' => $user->id, 'order_id' => $order->id, 'type' => 'order', 'quantity_change' => -1]);
        $manual = StockMovement::create(['product_id' => $movement->product_id, 'user_id' => $user->id, 'type' => 'receipt', 'quantity_change' => 1]);

        $this->get(route('stock-movements.show', $movement))->assertRedirect(route('login'));
        $this->actingAs($user)->get(route('stock-movements.show', $movement))->assertOk()->assertInertia(fn (Assert $page) => $page->where('order.can_view', false));
        $this->get(route('stock-movements.show', $manual))->assertOk()->assertInertia(fn (Assert $page) => $page->where('order', null));
        $this->actingAs(User::factory()->withAccess('applicant')->create(['is_active' => true]))->get(route('stock-movements.show', $movement))->assertForbidden();
    }
}
