<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Product;
use App\Models\User;
use App\Services\OrderService;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ProductLifecycleTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_unused_product_can_be_deleted_and_restored_with_identifiers_reserved(): void
    {
        $admin = User::factory()->withAccess('administrator', [])->create(['is_active' => true]);
        $product = Product::factory()->create(['barcode' => '001234', 'stock_quantity' => 0]);
        $this->actingAs($admin)->delete(route('products.destroy', $product))->assertSessionHasNoErrors();
        $this->assertSoftDeleted($product);
        $this->get(route('products.index', ['status' => 'deleted']))->assertInertia(fn (Assert $page) => $page->has('products.data', 1)->where('products.data.0.id', $product->id));
        $this->post(route('products.store'), ['sku' => $product->sku, 'barcode' => $product->barcode, 'name' => 'Товар', 'unit' => 'шт', 'supplier_price' => 0, 'exchange_rate' => 1, 'cost_price' => 0, 'sale_price' => 0])->assertSessionHasErrors(['sku', 'barcode']);
        $this->post(route('products.restore', $product))->assertSessionHasNoErrors();
        $this->assertNull($product->fresh()->deleted_at);
        $this->assertTrue($product->fresh()->is_active);
    }

    public function test_stock_and_history_prevent_deletion_and_stock_prevents_archiving(): void
    {
        $admin = User::factory()->withAccess('administrator', [])->create(['is_active' => true]);
        $product = Product::factory()->create(['stock_quantity' => 2]);
        $this->actingAs($admin)->delete(route('products.destroy', $product))->assertSessionHasErrors('product');
        $this->post(route('products.archive', $product))->assertSessionHasErrors('product');
        $this->post(route('stock-movements.store'), ['product_id' => $product->id, 'type' => 'adjustment', 'quantity_change' => -2])->assertSessionHasNoErrors();
        $this->delete(route('products.destroy', $product))->assertSessionHasErrors('product');
        $this->post(route('products.archive', $product))->assertSessionHasNoErrors();
        $this->assertFalse($product->fresh()->is_active);
        $this->get(route('products.index', ['status' => 'archived']))->assertInertia(fn (Assert $page) => $page->has('products.data', 1)->where('products.data.0.id', $product->id));
        $this->post(route('products.restore', $product))->assertSessionHasNoErrors();
        $this->assertTrue($product->fresh()->is_active);
    }

    public function test_archived_product_supports_returns_and_stock_adjustment_but_not_new_sales_or_receipts(): void
    {
        $admin = User::factory()->withAccess('administrator', [])->create(['is_active' => true]);
        $product = Product::factory()->create(['stock_quantity' => 1]);
        $client = Client::factory()->create();
        $order = app(OrderService::class)->create($admin, ['client_id' => $client->id], [['product_id' => $product->id, 'quantity' => 1, 'unit_price' => 10]]);
        $this->actingAs($admin)->post(route('products.archive', $product))->assertSessionHasNoErrors();
        $this->get(route('orders.show', $order))->assertOk();
        $this->get(route('orders.print', $order))->assertOk();
        $this->post(route('orders.store'), ['client_id' => $client->id, 'items' => [['product_id' => $product->id, 'quantity' => 1, 'unit_price' => 10]]])->assertSessionHasErrors('items.0.product_id');
        $this->post(route('stock-movements.store'), ['product_id' => $product->id, 'type' => 'receipt', 'quantity_change' => 1])->assertSessionHasErrors('product_id');
        $this->post(route('orders.returns.store', $order), ['cancel' => true, 'reason' => 'Возврат'])->assertSessionHasNoErrors();
        $this->assertSame('1.000', $product->fresh()->stock_quantity);
        $this->get(route('stock-movements.index'))->assertInertia(fn (Assert $page) => $page->has('products', 1)->where('products.0.is_active', false));
        $this->post(route('stock-movements.store'), ['product_id' => $product->id, 'type' => 'adjustment', 'quantity_change' => -1])->assertSessionHasNoErrors();
        $this->assertSame('0.000', $product->fresh()->stock_quantity);
    }

    public function test_only_administrator_can_change_product_lifecycle(): void
    {
        $user = User::factory()->withAccess('applicant', ['products'])->create(['is_active' => true]);
        $product = Product::factory()->create();
        $this->actingAs($user)->delete(route('products.destroy', $product))->assertForbidden();
        $this->post(route('products.archive', $product))->assertForbidden();
        $this->post(route('products.restore', $product))->assertForbidden();
    }
}
