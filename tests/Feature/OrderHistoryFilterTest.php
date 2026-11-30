<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class OrderHistoryFilterTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_sales_page_orders_active_clients_by_successful_sales_then_name(): void
    {
        $user = User::factory()->withAccess('administrator', [])->create(['is_active' => true]);
        $frequent = Client::factory()->create(['name' => 'Zara', 'is_active' => true]);
        $occasional = Client::factory()->create(['name' => 'Boris', 'is_active' => true]);
        $new = Client::factory()->create(['name' => 'Anna', 'is_active' => true]);
        $anotherNew = Client::factory()->create(['name' => 'Ivan', 'is_active' => true]);
        $inactive = Client::factory()->create(['is_active' => false]);
        Order::factory()->count(2)->create(['client_id' => $frequent->id, 'status' => 'completed']);
        Order::factory()->create(['client_id' => $occasional->id, 'status' => 'partially_returned']);
        Order::factory()->count(3)->create(['client_id' => $new->id, 'status' => 'cancelled']);
        Order::factory()->create(['client_id' => $new->id, 'status' => 'returned']);
        Order::factory()->count(3)->create(['client_id' => $inactive->id]);

        $this->actingAs($user)->get('/orders')->assertOk()
            ->assertInertia(fn (Assert $page) => $page->has('clients', 4)
                ->where('clients.0.id', $frequent->id)
                ->where('clients.1.id', $occasional->id)
                ->where('clients.2.id', $new->id)
                ->where('clients.3.id', $anotherNew->id));
    }

    public function test_client_ranking_only_counts_accessible_sales(): void
    {
        $user = User::factory()->withAccess('applicant', ['orders'])->create(['is_active' => true]);
        $ownClient = Client::factory()->create(['name' => 'Zara', 'is_active' => true]);
        $otherClient = Client::factory()->create(['name' => 'Anna', 'is_active' => true]);
        Order::factory()->create(['client_id' => $ownClient->id, 'created_by' => $user->id]);
        Order::factory()->count(2)->create(['client_id' => $otherClient->id]);

        $this->actingAs($user)->get('/orders')->assertOk()
            ->assertInertia(fn (Assert $page) => $page->has('clients', 2)
                ->where('clients.0.id', $ownClient->id)
                ->where('clients.1.id', $otherClient->id));
    }

    public function test_sales_page_provides_barcodes_for_available_active_products(): void
    {
        $user = User::factory()->withAccess('administrator', [])->create(['is_active' => true]);
        $product = Product::factory()->create(['barcode' => '0012345678905', 'is_active' => true, 'stock_quantity' => 2]);
        Product::factory()->create(['is_active' => false, 'stock_quantity' => 2]);
        Product::factory()->create(['is_active' => true, 'stock_quantity' => 0]);

        $this->actingAs($user)->get('/orders')->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Orders/Index')->has('products', 1)->where('products.0.id', $product->id)->where('products.0.barcode', '0012345678905'));
    }

    public function test_history_combines_filters_and_includes_period_boundaries(): void
    {
        $user = User::factory()->withAccess('administrator', [])->create(['is_active' => true]);
        $first = Order::factory()->create(['number' => 'MATCH-1', 'status' => 'completed', 'debt_amount' => 20, 'created_at' => '2026-11-01 00:00:00']);
        $last = Order::factory()->create(['number' => 'MATCH-2', 'status' => 'completed', 'debt_amount' => 10, 'created_at' => '2026-11-30 23:59:59']);
        Order::factory()->create(['number' => 'MATCH-3', 'status' => 'completed', 'debt_amount' => 0, 'created_at' => '2026-11-15 12:00:00']);
        Order::factory()->create(['number' => 'MATCH-4', 'status' => 'cancelled', 'debt_amount' => 10, 'created_at' => '2026-11-15 12:00:00']);
        Order::factory()->create(['number' => 'MATCH-5', 'status' => 'completed', 'debt_amount' => 10, 'created_at' => '2026-12-01 00:00:00']);
        Order::factory()->create(['number' => 'OTHER', 'status' => 'completed', 'debt_amount' => 10, 'created_at' => '2026-11-15 12:00:00']);

        $this->actingAs($user)->get(route('orders.history', ['search' => 'MATCH', 'from' => '2026-11-01', 'to' => '2026-11-30', 'status' => 'completed', 'debt' => 'with_debt']))
            ->assertOk()->assertInertia(fn (Assert $page) => $page->component('Orders/History')->has('orders', 2)->where('orders.0.id', $last->id)->where('orders.1.id', $first->id));
    }

    public function test_history_can_filter_orders_without_debt_and_by_end_date_only(): void
    {
        $user = User::factory()->withAccess('administrator', [])->create(['is_active' => true]);
        $paid = Order::factory()->create(['debt_amount' => 0, 'created_at' => '2026-11-30 12:00:00']);
        Order::factory()->create(['debt_amount' => 1, 'created_at' => '2026-11-30 12:00:00']);
        Order::factory()->create(['debt_amount' => 0, 'created_at' => '2026-12-01 00:00:00']);

        $this->actingAs($user)->get(route('orders.history', ['to' => '2026-11-30', 'debt' => 'without_debt']))
            ->assertOk()->assertInertia(fn (Assert $page) => $page->has('orders', 1)->where('orders.0.id', $paid->id));
    }

    public function test_applicant_cannot_see_other_users_orders_when_filtering(): void
    {
        $user = User::factory()->withAccess('applicant', ['orders'])->create(['is_active' => true]);
        $own = Order::factory()->create(['created_by' => $user->id, 'debt_amount' => 10]);
        Order::factory()->create(['debt_amount' => 10]);

        $this->actingAs($user)->get(route('orders.history', ['debt' => 'with_debt']))
            ->assertOk()->assertInertia(fn (Assert $page) => $page->has('orders', 1)->where('orders.0.id', $own->id));
    }

    public function test_recent_orders_and_dashboard_exclude_other_users_orders_without_permission(): void
    {
        $user = User::factory()->withAccess('applicant', ['orders'])->create(['is_active' => true]);
        $own = Order::factory()->create(['created_by' => $user->id, 'total_amount' => 50, 'debt_amount' => 10]);
        Order::factory()->create(['total_amount' => 100, 'debt_amount' => 20]);

        $this->actingAs($user)->get('/orders')->assertOk()
            ->assertInertia(fn (Assert $page) => $page->has('orders.data', 1)->where('orders.data.0.id', $own->id)->where('orders.total', 1));
        $this->get('/')->assertOk()
            ->assertInertia(fn (Assert $page) => $page->has('orders', 1)->where('orders.0.id', $own->id)->where('stats.sales_tjs', 50)->where('stats.debts_tjs', 10));
    }

    public function test_sales_page_paginates_orders_in_newest_first_order(): void
    {
        $user = User::factory()->withAccess('administrator', [])->create(['is_active' => true]);
        $orders = Order::factory()->count(6)->create(['created_at' => '2026-11-01 12:00:00']);

        $this->actingAs($user)->get('/orders')->assertOk()
            ->assertInertia(fn (Assert $page) => $page->has('orders.data', 5)->where('orders.total', 6)->where('orders.data.0.id', $orders->last()->id));

        $this->get('/orders?page=2')->assertOk()
            ->assertInertia(fn (Assert $page) => $page->has('orders.data', 1)->where('orders.current_page', 2)->where('orders.data.0.id', $orders->first()->id));
    }
}
