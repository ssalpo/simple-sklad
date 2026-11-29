<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ProductCatalogTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_new_product_defaults_to_tjs(): void
    {
        $user = User::factory()->withAccess('administrator')->create(['is_active' => true]);

        $this->actingAs($user)->post(route('products.store'), ['sku' => 'DEFAULT-1', 'name' => 'Товар', 'unit' => 'шт', 'supplier_price' => 10, 'exchange_rate' => 1, 'cost_price' => 10, 'sale_price' => 20])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertDatabaseHas('products', ['sku' => 'DEFAULT-1', 'supplier_currency' => 'TJS']);
    }

    public function test_product_purchase_currency_is_saved_and_invalid_currencies_are_rejected(): void
    {
        $user = User::factory()->withAccess('administrator')->create(['is_active' => true]);
        $data = ['sku' => 'CNY-1', 'name' => 'Товар', 'unit' => 'шт', 'supplier_price' => 10, 'supplier_currency' => 'CNY', 'exchange_rate' => 1.5, 'cost_price' => 15, 'sale_price' => 20];

        $this->actingAs($user)->post(route('products.store'), $data)->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('products', ['sku' => 'CNY-1', 'supplier_currency' => 'CNY', 'cost_price' => 15]);

        $data['sku'] = 'INVALID';
        $data['supplier_currency'] = 'EUR';
        $this->post(route('products.store'), $data)->assertSessionHasErrors('supplier_currency');
        $data['supplier_currency'] = 'TJS';
        $this->post(route('products.store'), $data)->assertSessionHasErrors('exchange_rate');
        $this->assertDatabaseMissing('products', ['sku' => 'INVALID']);
    }

    public function test_catalog_filters_and_paginates_products(): void
    {
        $user = User::factory()->withAccess('administrator', [])->create(['is_active' => true]);
        Product::factory()->count(16)->create(['name' => 'Match product', 'stock_quantity' => 5]);
        Product::factory()->create(['name' => 'Match empty', 'stock_quantity' => 0]);
        Product::factory()->create(['name' => 'Other product', 'stock_quantity' => 5]);

        $this->actingAs($user)->get(route('products.index', ['search' => 'Match', 'stock' => 'available', 'page' => 2]))
            ->assertOk()->assertInertia(fn (Assert $page) => $page->component('Products/Index')
            ->where('products.total', 16)->where('products.current_page', 2)->has('products.data', 1)
            ->where('filters.search', 'Match')->where('filters.stock', 'available'));
    }

    public function test_search_matches_barcode_and_stock_filter(): void
    {
        $user = User::factory()->withAccess('administrator', [])->create(['is_active' => true]);
        $product = Product::factory()->create(['barcode' => '0012345678905', 'stock_quantity' => 0]);
        Product::factory()->create(['barcode' => '0012345678906', 'stock_quantity' => 3]);

        $this->actingAs($user)->get(route('products.index', ['search' => '001234', 'stock' => 'empty']))
            ->assertOk()->assertInertia(fn (Assert $page) => $page->has('products.data', 1)->where('products.data.0.id', $product->id));
    }

    public function test_product_can_be_edited_and_its_existing_identifiers_kept(): void
    {
        $user = User::factory()->withAccess('administrator', [])->create(['is_active' => true]);
        $product = Product::factory()->create(['barcode' => '0012345678905']);
        $data = ['sku' => $product->sku, 'barcode' => $product->barcode, 'name' => 'Новое название', 'unit' => 'шт', 'supplier_price' => 2, 'exchange_rate' => 10, 'cost_price' => 20, 'sale_price' => 30];

        $this->actingAs($user)->get(route('products.create'))->assertOk()->assertInertia(fn (Assert $page) => $page->component('Products/Form'));
        $this->get(route('products.edit', $product))->assertOk()->assertInertia(fn (Assert $page) => $page->component('Products/Form')->where('product.id', $product->id));
        $this->put(route('products.update', $product), $data)->assertRedirect(route('products.index'))->assertSessionHasNoErrors();
        $this->assertDatabaseHas('products', ['id' => $product->id, 'name' => 'Новое название', 'barcode' => $product->barcode]);

        $other = Product::factory()->create(['barcode' => '987654321']);
        $data['barcode'] = $other->barcode;
        $data['sku'] = $other->sku;
        $this->put(route('products.update', $product), $data)->assertSessionHasErrors(['barcode', 'sku']);
    }

    public function test_product_editing_requires_product_permission(): void
    {
        $user = User::factory()->withAccess('applicant', ['clients'])->create(['is_active' => true]);
        $product = Product::factory()->create();
        $this->actingAs($user)->get(route('products.create'))->assertForbidden();
        $this->get(route('products.edit', $product))->assertForbidden();
        $this->put(route('products.update', $product), [])->assertForbidden();
    }
}
