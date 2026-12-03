<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\InventorySetting;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductBatch;
use App\Models\User;
use App\Services\OrderService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class BatchInventoryTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_receipt_requires_expiry_for_tracked_products_and_preserves_batch_cost(): void
    {
        $this->travelTo(Carbon::parse('2026-12-03 12:00:00', 'Asia/Dushanbe'));
        $user = User::factory()->withAccess('administrator')->create(['is_active' => true]);
        $product = Product::factory()->create(['tracks_expiry' => true]);
        $data = ['product_id' => $product->id, 'type' => 'receipt', 'quantity_change' => 2.125, 'purchase_unit_cost' => 12, 'purchase_currency' => 'CNY', 'exchange_rate' => 1.5, 'manufacturer_number' => 'LOT-1', 'manufactured_at' => '2026-12-01'];

        $this->actingAs($user)->post(route('stock-movements.store'), $data)->assertSessionHasErrors('expires_at');
        $this->assertDatabaseCount('product_batches', 0);
        $this->post(route('stock-movements.store'), [...$data, 'expires_at' => '2027-01-01'])->assertSessionHasNoErrors()->assertRedirect();

        $batch = ProductBatch::query()->sole();
        $this->assertSame('2.125', $batch->stock_quantity);
        $this->assertSame('18.00', $batch->unit_cost);
        $this->assertSame('2026-12-03', $batch->received_at->toDateString());
        $this->assertSame('2.125', $product->fresh()->stock_quantity);
        $this->assertDatabaseHas('stock_movements', ['product_batch_id' => $batch->id, 'unit_cost' => 18]);
        $this->assertDatabaseHas('activity_log', ['description' => 'stock.moved', 'causer_id' => $user->id]);
    }

    public function test_repeated_manufacturer_number_creates_independent_receipt_batches(): void
    {
        $user = User::factory()->withAccess('administrator')->create(['is_active' => true]);
        $product = Product::factory()->create();
        $data = ['product_id' => $product->id, 'type' => 'receipt', 'quantity_change' => 2, 'manufacturer_number' => 'SAME'];

        $this->actingAs($user)->post(route('stock-movements.store'), $data)->assertSessionHasNoErrors();
        $this->post(route('stock-movements.store'), $data)->assertSessionHasNoErrors();

        $this->assertDatabaseCount('product_batches', 2);
        $this->assertSame(2, ProductBatch::query()->distinct()->count('number'));
        $this->assertSame('4.000', $product->fresh()->stock_quantity);
    }

    public function test_sale_uses_fefo_with_receipt_and_id_tiebreakers_and_undated_last(): void
    {
        $this->freezeTime();
        $user = User::factory()->withAccess('administrator')->create(['is_active' => true]);
        $product = Product::factory()->create(['cost_price' => 99]);
        $undated = ProductBatch::factory()->for($product)->create(['stock_quantity' => 3, 'unit_cost' => 50]);
        $laterReceipt = ProductBatch::factory()->for($product)->expiringIn(2)->create(['received_at' => now()->toDateString(), 'stock_quantity' => 2, 'unit_cost' => 20]);
        $first = ProductBatch::factory()->for($product)->expiringIn(2)->create(['received_at' => now()->subDay()->toDateString(), 'stock_quantity' => 2, 'unit_cost' => 10]);
        $sameDateLaterId = ProductBatch::factory()->for($product)->expiringIn(2)->create(['received_at' => now()->subDay()->toDateString(), 'stock_quantity' => 2, 'unit_cost' => 15]);

        $this->actingAs($user)->post(route('orders.store'), $this->sale($product, 5))->assertSessionHasNoErrors();

        $item = Order::query()->sole()->items()->sole();
        $this->assertSame('70.00', $item->line_cost);
        $this->assertSame('14.00', $item->unit_cost);
        $this->assertSame('0.000', $first->fresh()->stock_quantity);
        $this->assertSame('0.000', $sameDateLaterId->fresh()->stock_quantity);
        $this->assertSame('1.000', $laterReceipt->fresh()->stock_quantity);
        $this->assertSame('3.000', $undated->fresh()->stock_quantity);
        $this->assertSame('4.000', $product->fresh()->stock_quantity);
        $this->assertDatabaseCount('order_item_batches', 3);
        $this->assertDatabaseCount('stock_movements', 3);
        $product->update(['cost_price' => 1]);
        $this->assertSame('70.00', $item->fresh()->line_cost);
    }

    public function test_blocked_expired_stock_is_excluded_even_with_confirmation(): void
    {
        $this->freezeTime();
        $user = User::factory()->withAccess('administrator')->create(['is_active' => true]);
        $product = Product::factory()->create();
        ProductBatch::factory()->for($product)->expiringIn(-1)->create(['stock_quantity' => 10]);

        $this->actingAs($user)->post(route('orders.store'), [...$this->sale($product, 1), 'expired_sale_confirmed' => true])->assertSessionHasErrors('items');
        $this->assertDatabaseCount('orders', 0);
        $this->assertDatabaseCount('stock_movements', 0);
        $this->assertSame('10.000', $product->fresh()->stock_quantity);
        $this->get(route('orders.index'))->assertInertia(fn (Assert $page) => $page->has('products', 0));
    }

    public function test_expired_sale_requires_confirmation_when_allowed_and_is_audited(): void
    {
        $this->freezeTime();
        $user = User::factory()->withAccess('administrator')->create(['is_active' => true]);
        InventorySetting::query()->whereKey(1)->update(['block_expired_sales' => false]);
        $product = Product::factory()->create();
        $batch = ProductBatch::factory()->for($product)->expiringIn(-1)->create(['stock_quantity' => 3]);
        $data = $this->sale($product, 1);

        $this->actingAs($user)->post(route('orders.store'), $data)->assertSessionHasErrors('expired_sale_confirmed');
        $this->assertDatabaseCount('orders', 0);
        $this->assertSame('3.000', $batch->fresh()->stock_quantity);
        $this->post(route('orders.store'), [...$data, 'expired_sale_confirmed' => true])->assertSessionHasNoErrors();

        $this->assertSame('2.000', $batch->fresh()->stock_quantity);
        $this->assertDatabaseHas('activity_log', ['description' => 'order.expired_stock_sold', 'causer_id' => $user->id]);
    }

    public function test_today_is_sellable_until_midnight_in_dushanbe(): void
    {
        $this->travelTo(Carbon::parse('2026-12-03 23:59:00', 'Asia/Dushanbe'));
        $user = User::factory()->withAccess('administrator')->create(['is_active' => true]);
        $product = Product::factory()->create();
        ProductBatch::factory()->for($product)->create(['expires_at' => '2026-12-03', 'stock_quantity' => 2]);

        $this->actingAs($user)->post(route('orders.store'), $this->sale($product, 1))->assertSessionHasNoErrors();
        $this->travel(2)->minutes();
        $this->post(route('orders.store'), $this->sale($product, 1))->assertSessionHasErrors('items');

        $this->assertDatabaseCount('orders', 1);
        $this->assertSame('1.000', $product->fresh()->stock_quantity);
    }

    public function test_insufficient_second_product_rolls_back_all_allocations_and_inventory_audit(): void
    {
        $user = User::factory()->withAccess('administrator')->create(['is_active' => true]);
        $first = Product::factory()->create(['stock_quantity' => 2]);
        $second = Product::factory()->create(['stock_quantity' => 1]);
        $data = $this->sale($first, 2);
        $data['items'][] = ['product_id' => $second->id, 'quantity' => 2, 'unit_price' => 30];

        $this->actingAs($user)->post(route('orders.store'), $data)->assertSessionHasErrors('items');

        $this->assertDatabaseCount('orders', 0);
        $this->assertDatabaseCount('order_item_batches', 0);
        $this->assertDatabaseCount('stock_movements', 0);
        $this->assertSame('2.000', $first->fresh()->stock_quantity);
        $this->assertDatabaseMissing('activity_log', ['description' => 'stock.moved']);
    }

    public function test_partial_return_requires_batches_and_restores_exact_cost_and_reversal(): void
    {
        $this->freezeTime();
        $user = User::factory()->withAccess('administrator')->create(['is_active' => true]);
        $product = Product::factory()->create();
        $first = ProductBatch::factory()->for($product)->expiringIn(1)->create(['stock_quantity' => 2, 'unit_cost' => 10]);
        $second = ProductBatch::factory()->for($product)->expiringIn(20)->create(['stock_quantity' => 3, 'unit_cost' => 20]);
        $order = app(OrderService::class)->create($user, ['client_id' => Client::factory()->create()->id], [['product_id' => $product->id, 'quantity' => 4, 'unit_price' => 30]]);
        $item = $order->items()->sole();
        $allocation = $item->batchAllocations()->where('product_batch_id', $second->id)->sole();
        $data = ['cancel' => false, 'reason' => 'Возврат', 'returns' => [['item_id' => $item->id, 'quantity' => 1]]];

        $this->actingAs($user)->post(route('orders.returns.store', $order), $data)->assertSessionHasErrors('returns');
        $this->assertSame('60.00', $item->fresh()->line_cost);
        $data['returns'][0]['batches'] = [['allocation_id' => $allocation->id, 'quantity' => 1]];
        $this->post(route('orders.returns.store', $order), $data)->assertSessionHasNoErrors();

        $this->assertSame('40.00', $item->fresh()->line_cost);
        $this->assertSame('2.000', $second->fresh()->stock_quantity);
        $this->assertSame('0.000', $first->fresh()->stock_quantity);
        $operation = $order->movements()->where('type', 'return')->sole()->return_operation_id;
        $this->post(route('orders.returns.reverse', [$order, $operation]), ['reason' => 'Ошибка', 'money_confirmed' => true])->assertSessionHasNoErrors();
        $this->assertSame('60.00', $item->fresh()->line_cost);
        $this->assertSame('1.000', $second->fresh()->stock_quantity);
        $this->assertSame('0.000', $allocation->fresh()->returned_quantity);
    }

    public function test_cancel_restores_expired_original_batch_without_making_it_sellable(): void
    {
        $this->freezeTime();
        $user = User::factory()->withAccess('administrator')->create(['is_active' => true]);
        $product = Product::factory()->create();
        $batch = ProductBatch::factory()->for($product)->expiringIn(0)->create(['stock_quantity' => 2]);
        $order = app(OrderService::class)->create($user, ['client_id' => Client::factory()->create()->id], [['product_id' => $product->id, 'quantity' => 2, 'unit_price' => 30]]);
        $this->travel(1)->days();

        $this->actingAs($user)->post(route('orders.returns.store', $order), ['cancel' => true, 'reason' => 'Отмена'])->assertSessionHasNoErrors();

        $this->assertSame('2.000', $batch->fresh()->stock_quantity);
        $this->assertSame('0.00', $order->items()->sole()->line_cost);
        $this->get(route('orders.index'))->assertInertia(fn (Assert $page) => $page->has('products', 0));
    }

    public function test_reversal_uses_original_batch_even_if_another_batch_has_stock(): void
    {
        $this->freezeTime();
        $user = User::factory()->withAccess('administrator')->create(['is_active' => true]);
        $product = Product::factory()->create(['stock_quantity' => 1]);
        $order = app(OrderService::class)->create($user, ['client_id' => Client::factory()->create()->id], [['product_id' => $product->id, 'quantity' => 1, 'unit_price' => 30]]);
        $this->actingAs($user)->post(route('orders.returns.store', $order), ['cancel' => true, 'reason' => 'Ошибка'])->assertSessionHasNoErrors();
        $operation = $order->movements()->where('type', 'return')->sole()->return_operation_id;
        app(OrderService::class)->create($user, ['client_id' => Client::factory()->create()->id], [['product_id' => $product->id, 'quantity' => 1, 'unit_price' => 30]]);
        ProductBatch::factory()->for($product)->create(['stock_quantity' => 10]);

        $this->post(route('orders.returns.reverse', [$order, $operation]), ['reason' => 'Ошибка', 'money_confirmed' => true])->assertSessionHasErrors('items');

        $this->assertSame('cancelled', $order->fresh()->status);
        $this->assertSame('10.000', $product->fresh()->stock_quantity);
    }

    public function test_writeoff_requires_reason_and_rejects_another_products_batch(): void
    {
        $user = User::factory()->withAccess('administrator')->create(['is_active' => true]);
        $product = Product::factory()->create(['stock_quantity' => 2]);
        $batch = $product->batches()->sole();
        $other = ProductBatch::factory()->create(['stock_quantity' => 3]);
        $data = ['product_id' => $product->id, 'product_batch_id' => $batch->id, 'type' => 'writeoff', 'quantity_change' => -1];

        $this->actingAs($user)->post(route('stock-movements.store'), $data)->assertSessionHasErrors('note');
        $this->post(route('stock-movements.store'), [...$data, 'note' => 'Просрочка', 'product_batch_id' => $other->id])->assertSessionHasErrors('product_batch_id');
        $this->post(route('stock-movements.store'), [...$data, 'note' => 'Просрочка'])->assertSessionHasNoErrors();

        $this->assertSame('1.000', $batch->fresh()->stock_quantity);
        $this->assertSame('3.000', $other->fresh()->stock_quantity);
        $this->assertDatabaseHas('stock_movements', ['type' => 'writeoff', 'product_batch_id' => $batch->id, 'note' => 'Просрочка']);
    }

    public function test_ambiguous_adjustment_requires_selected_batch_and_cannot_overdraw_it(): void
    {
        $user = User::factory()->withAccess('administrator')->create(['is_active' => true]);
        $product = Product::factory()->create(['stock_quantity' => 2]);
        $batch = ProductBatch::factory()->for($product)->create(['stock_quantity' => 1]);
        $data = ['product_id' => $product->id, 'type' => 'adjustment', 'quantity_change' => -2];

        $this->actingAs($user)->post(route('stock-movements.store'), $data)->assertSessionHasErrors('product_batch_id');
        $this->post(route('stock-movements.store'), [...$data, 'product_batch_id' => $batch->id])->assertSessionHasErrors('items');

        $this->assertSame('3.000', $product->fresh()->stock_quantity);
        $this->assertDatabaseCount('stock_movements', 0);
    }

    public function test_only_administrator_can_toggle_expired_sales_and_changes_are_audited(): void
    {
        $this->put(route('inventory-settings.update'), ['block_expired_sales' => false])->assertRedirect(route('login'));
        $warehouse = User::factory()->withAccess('warehouse', ['stock'])->create(['is_active' => true]);
        $this->actingAs($warehouse)->put(route('inventory-settings.update'), ['block_expired_sales' => false])->assertForbidden();
        $this->assertTrue(InventorySetting::blocksExpiredSales());
        $admin = User::factory()->withAccess('administrator')->create(['is_active' => true]);
        $this->actingAs($admin)->put(route('inventory-settings.update'), ['block_expired_sales' => 'invalid'])->assertSessionHasErrors('block_expired_sales');
        $this->put(route('inventory-settings.update'), ['block_expired_sales' => false])->assertSessionHasNoErrors();
        $this->assertFalse(InventorySetting::blocksExpiredSales());
        $this->assertDatabaseHas('activity_log', ['description' => 'inventory.expired_sales_setting_updated', 'causer_id' => $admin->id]);
        $this->put(route('inventory-settings.update'), ['block_expired_sales' => true])->assertSessionHasNoErrors();
        $this->assertTrue(InventorySetting::blocksExpiredSales());
    }

    public function test_expiry_summary_boundaries_exclude_empty_batches_in_both_settings_modes(): void
    {
        $this->travelTo(Carbon::parse('2026-12-03 12:00:00', 'Asia/Dushanbe'));
        $user = User::factory()->withAccess('administrator')->create(['is_active' => true]);
        $product = Product::factory()->create();
        foreach ([-1, 0, 7, 8, 30, 31] as $days) {
            ProductBatch::factory()->for($product)->expiringIn($days)->create(['stock_quantity' => 1]);
        }
        ProductBatch::factory()->for($product)->expiringIn(-3)->create();
        ProductBatch::factory()->for($product)->create(['stock_quantity' => 2]);

        $this->actingAs($user)->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page->where('expirySummary', ['expired' => 1, 'critical' => 2, 'soon' => 2, 'total' => 5]));
        InventorySetting::query()->whereKey(1)->update(['block_expired_sales' => false]);
        $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page->where('expirySummary.total', 5));
        $this->get('/product-batches?status=critical')->assertInertia(fn (Assert $page) => $page->where('batches.total', 2)->where('batches.data.0.days_remaining', 0));
        $this->get('/product-batches?status=expired')->assertInertia(fn (Assert $page) => $page->where('batches.data.0.expiry_status', 'expired')->where('batches.data.0.days_remaining', -1));
        $this->get('/product-batches?status=soon')->assertInertia(fn (Assert $page) => $page->where('batches.total', 2));
        $this->get('/product-batches?status=undated')->assertInertia(fn (Assert $page) => $page->where('batches.total', 1));
    }

    public function test_batch_filters_paginate_and_details_show_movements_with_stock_access(): void
    {
        $this->freezeTime();
        $user = User::factory()->withAccess('administrator')->create(['is_active' => true]);
        $product = Product::factory()->create(['barcode' => '0012345']);
        ProductBatch::factory()->count(21)->for($product)->expiringIn(10)->create(['stock_quantity' => 1, 'manufacturer_number' => 'FIND-ME']);
        ProductBatch::factory()->for($product)->expiringIn(-1)->create(['stock_quantity' => 1, 'manufacturer_number' => 'FIND-ME']);
        $this->actingAs($user)->get('/product-batches?search=FIND-ME&status=soon&page=2')->assertOk()->assertInertia(fn (Assert $page) => $page->where('batches.total', 21)->where('batches.current_page', 2)->has('batches.data', 1));
        $this->get('/product-batches?search=0012345&status=expired')->assertInertia(fn (Assert $page) => $page->where('batches.total', 1));
        $batch = ProductBatch::query()->firstOrFail();
        $this->get(route('product-batches.show', $batch))->assertOk()->assertInertia(fn (Assert $page) => $page->where('batch.id', $batch->id)->where('movements.total', 0));
        $this->get('/product-batches?from=2026-12-31&to=2026-12-01')->assertSessionHasErrors('to');
        $this->actingAs(User::factory()->withAccess('applicant')->create(['is_active' => true]))->get(route('product-batches.index'))->assertForbidden();
        $this->get(route('product-batches.show', $batch))->assertForbidden();
        $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page->where('expirySummary', null));
    }

    public function test_sale_and_writeoff_remove_alerts_when_the_batch_becomes_empty(): void
    {
        $this->freezeTime();
        $user = User::factory()->withAccess('administrator')->create(['is_active' => true]);
        $product = Product::factory()->create();
        $batch = ProductBatch::factory()->for($product)->expiringIn(1)->create(['stock_quantity' => 1]);

        $this->actingAs($user)->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page->where('expirySummary.total', 1));
        $this->post(route('orders.store'), $this->sale($product, 1))->assertSessionHasNoErrors();
        $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page->where('expirySummary.total', 0));
        $this->post(route('stock-movements.store'), ['product_id' => $product->id, 'product_batch_id' => $batch->id, 'type' => 'adjustment', 'quantity_change' => 1])->assertSessionHasNoErrors();
        $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page->where('expirySummary.total', 1));
        $this->post(route('stock-movements.store'), ['product_id' => $product->id, 'product_batch_id' => $batch->id, 'type' => 'writeoff', 'quantity_change' => -1, 'note' => 'Брак'])->assertSessionHasNoErrors();
        $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page->where('expirySummary.total', 0));
    }

    public function test_partial_return_rejects_foreign_allocation_and_incorrect_batch_totals(): void
    {
        $this->freezeTime();
        $user = User::factory()->withAccess('administrator')->create(['is_active' => true]);
        $product = Product::factory()->create();
        ProductBatch::factory()->for($product)->expiringIn(1)->create(['stock_quantity' => 2]);
        ProductBatch::factory()->for($product)->expiringIn(2)->create(['stock_quantity' => 2]);
        $order = app(OrderService::class)->create($user, ['client_id' => Client::factory()->create()->id], [['product_id' => $product->id, 'quantity' => 4, 'unit_price' => 30]]);
        $item = $order->items()->sole();
        $allocation = $item->batchAllocations()->firstOrFail();
        $data = ['cancel' => false, 'reason' => 'Ошибка', 'returns' => [['item_id' => $item->id, 'quantity' => 1, 'batches' => [['allocation_id' => $allocation->id, 'quantity' => 0.5]]]]];

        $this->actingAs($user)->post(route('orders.returns.store', $order), $data)->assertSessionHasErrors('returns');
        $data['returns'][0]['batches'] = [['allocation_id' => $allocation->id + 999, 'quantity' => 1]];
        $this->post(route('orders.returns.store', $order), $data)->assertSessionHasErrors('returns');

        $this->assertSame('0.000', $item->fresh()->returned_quantity);
        $this->assertSame('0.000', $product->fresh()->stock_quantity);
        $this->assertDatabaseMissing('stock_movements', ['type' => 'return']);
    }

    public function test_fractional_batch_cost_is_recalculated_from_allocations_after_return(): void
    {
        $user = User::factory()->withAccess('administrator')->create(['is_active' => true]);
        $product = Product::factory()->create();
        $first = ProductBatch::factory()->for($product)->create(['stock_quantity' => 0.125, 'unit_cost' => 10.01]);
        $second = ProductBatch::factory()->for($product)->create(['stock_quantity' => 0.375, 'unit_cost' => 20.03]);
        $this->actingAs($user)->post(route('orders.store'), $this->sale($product, 0.5))->assertSessionHasNoErrors();
        $order = Order::query()->sole();
        $item = $order->items()->sole();
        $allocation = $item->batchAllocations()->where('product_batch_id', $second->id)->sole();
        $this->assertSame('8.76', $item->line_cost);

        $this->post(route('orders.returns.store', $order), ['cancel' => false, 'reason' => 'Возврат', 'returns' => [['item_id' => $item->id, 'quantity' => 0.125, 'batches' => [['allocation_id' => $allocation->id, 'quantity' => 0.125]]]]])->assertSessionHasNoErrors();

        $this->assertSame('6.26', $item->fresh()->line_cost);
        $this->assertSame('0.125', $second->fresh()->stock_quantity);
        $this->assertSame('0.000', $first->fresh()->stock_quantity);
    }

    public function test_existing_batches_have_unique_short_numbers_and_are_searchable_by_them(): void
    {
        $user = User::factory()->withAccess('administrator')->create(['is_active' => true]);
        $product = Product::factory()->create();
        $batch = ProductBatch::factory()->for($product)->create(['id' => 123, 'stock_quantity' => 2]);
        ProductBatch::factory()->for($product)->create(['id' => 124, 'stock_quantity' => 2]);

        $this->actingAs($user)->get('/product-batches?search=B-000123')->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('batches.total', 1)->where('batches.data.0.id', $batch->id)->where('batches.data.0.display_number', 'B-000123'));
        $this->get('/product-batches?search=B-000124')->assertInertia(fn (Assert $page) => $page->where('batches.total', 1)->where('batches.data.0.display_number', 'B-000124'));
        $this->get(route('product-batches.show', $batch))->assertInertia(fn (Assert $page) => $page->where('batch.display_number', 'B-000123'));
        $this->post(route('stock-movements.store'), ['product_id' => $product->id, 'product_batch_id' => $batch->id, 'type' => 'adjustment', 'quantity_change' => 1])->assertSessionHasNoErrors();
        $this->get('/stock-movements?batch=B-000123')->assertInertia(fn (Assert $page) => $page->where('movements.total', 1)->where('movements.data.0.batch.display_number', 'B-000123'));
        $this->get('/stock-movements?batch=B-000124')->assertInertia(fn (Assert $page) => $page->where('movements.total', 0));
    }

    public function test_receipts_can_generate_short_lot_numbers_and_preserve_manual_numbers(): void
    {
        $user = User::factory()->withAccess('administrator')->create(['is_active' => true]);
        $product = Product::factory()->create();
        $data = ['product_id' => $product->id, 'type' => 'receipt', 'quantity_change' => 1, 'generate_manufacturer_number' => true, 'manufacturer_number' => 'Не использовать'];

        $this->actingAs($user)->post(route('stock-movements.store'), $data)->assertSessionHasNoErrors();
        $first = ProductBatch::query()->sole();
        $this->assertSame('LOT-000001', $first->manufacturer_number);
        $this->post(route('stock-movements.store'), $data)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('product_batches', ['manufacturer_number' => 'LOT-000002']);
        $this->post(route('stock-movements.store'), [...$data, 'generate_manufacturer_number' => false, 'manufacturer_number' => 'FACTORY-42'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('product_batches', ['manufacturer_number' => 'FACTORY-42']);
        $this->get('/product-batches?search=LOT-000001')->assertInertia(fn (Assert $page) => $page->where('batches.total', 1)->where('batches.data.0.manufacturer_number', 'LOT-000001'));
        $this->assertDatabaseHas('activity_log', ['description' => 'stock.moved', 'subject_id' => $first->movements()->sole()->id, 'causer_id' => $user->id]);
    }

    public function test_autogeneration_is_validated_and_does_not_rename_existing_batches_on_adjustment(): void
    {
        $user = User::factory()->withAccess('administrator')->create(['is_active' => true]);
        $product = Product::factory()->create();
        $data = ['product_id' => $product->id, 'type' => 'receipt', 'quantity_change' => 1];

        $this->actingAs($user)->post(route('stock-movements.store'), [...$data, 'generate_manufacturer_number' => 'invalid'])->assertSessionHasErrors('generate_manufacturer_number');
        $this->assertDatabaseCount('product_batches', 0);
        $this->post(route('stock-movements.store'), [...$data, 'generate_manufacturer_number' => false])->assertSessionHasNoErrors();
        $batch = ProductBatch::query()->sole();
        $this->assertNull($batch->manufacturer_number);
        $this->post(route('stock-movements.store'), [...$data, 'type' => 'adjustment', 'product_batch_id' => $batch->id, 'generate_manufacturer_number' => true])->assertSessionHasNoErrors();
        $this->assertNull($batch->fresh()->manufacturer_number);
    }

    /** @return array{client_id: int, items: array<int, array{product_id: int, quantity: float, unit_price: int}>} */
    private function sale(Product $product, float $quantity): array
    {
        return ['client_id' => Client::factory()->create()->id, 'items' => [['product_id' => $product->id, 'quantity' => $quantity, 'unit_price' => 30]]];
    }
}
