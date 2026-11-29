<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ProfitReportTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_report_defaults_to_current_month_and_calculates_profit_from_remaining_items(): void
    {
        $this->travelTo(now()->setDate(2026, 11, 28)->startOfDay());
        $user = User::factory()->withAccess('administrator')->create(['is_active' => true]);
        $order = Order::factory()->create(['total_amount' => 150, 'debt_amount' => 30, 'status' => 'partially_returned', 'created_at' => '2026-11-01 00:00:00']);
        $order->items()->create(['product_id' => Product::factory()->create()->id, 'quantity' => 2, 'unit_price' => 75, 'unit_cost' => 40, 'line_total' => 150, 'line_cost' => 80]);
        Order::factory()->create(['status' => 'cancelled', 'total_amount' => 500, 'created_at' => '2026-11-15']);
        Order::factory()->create(['total_amount' => 500, 'created_at' => '2026-10-31 23:59:59']);

        $this->actingAs($user)->get(route('reports.profit'))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Reports/Profit')->where('filters.from', '2026-11-01')->where('filters.to', '2026-11-28')->where('summary.orders', 1)->where('summary.revenue', 150)->where('summary.cost', 80)->where('summary.profit', 70)->where('summary.debt', 30)->has('orders', 1)->where('orders.0.id', $order->id));
        $this->get(route('dashboard'))->assertOk()->assertInertia(fn (Assert $page) => $page->where('stats.month_profit', 70)->where('stats.month_orders', 1));
    }

    public function test_report_restricts_sales_to_the_creator_without_all_orders_permission(): void
    {
        $user = User::factory()->withAccess('applicant', ['reports'])->create(['is_active' => true]);
        $own = Order::factory()->create(['created_by' => $user->id, 'created_at' => '2026-11-30 23:59:59']);
        Order::factory()->create(['created_at' => '2026-11-15']);

        $this->actingAs($user)->get(route('reports.profit', ['from' => '2026-11-01', 'to' => '2026-11-30']))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->has('orders', 1)->where('orders.0.id', $own->id));
    }

    public function test_invalid_period_is_rejected_and_report_requires_access(): void
    {
        $user = User::factory()->withAccess('applicant', ['reports'])->create(['is_active' => true]);
        $this->actingAs($user)->from('/reports/profit')->get(route('reports.profit', ['from' => '2026-11-30', 'to' => '2026-11-01']))->assertSessionHasErrors('to');
        $other = User::factory()->withAccess('applicant', [])->create(['is_active' => true]);
        $this->actingAs($other)->get(route('reports.profit'))->assertForbidden();
        $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page->where('stats.month_profit', null));
    }

    public function test_filters_combine_and_recalculate_totals(): void
    {
        $user = User::factory()->withAccess('administrator')->create(['is_active' => true]);
        $client = Client::factory()->create(['name' => 'Клиент Альфа']);
        $product = Product::factory()->create();
        $match = Order::factory()->create(['client_id' => $client->id, 'status' => 'partially_returned', 'total_amount' => 100, 'debt_amount' => 20, 'created_at' => '2026-11-10']);
        $match->items()->create(['product_id' => $product->id, 'quantity' => 1, 'unit_price' => 100, 'unit_cost' => 120, 'line_total' => 100, 'line_cost' => 120]);
        $other = Order::factory()->create(['client_id' => $client->id, 'status' => 'partially_returned', 'total_amount' => 200, 'debt_amount' => 20, 'created_at' => '2026-11-11']);
        $other->items()->create(['product_id' => $product->id, 'quantity' => 1, 'unit_price' => 200, 'unit_cost' => 50, 'line_total' => 200, 'line_cost' => 50]);
        Order::factory()->create(['client_id' => $client->id, 'status' => 'completed', 'total_amount' => 100, 'debt_amount' => 0, 'created_at' => '2026-11-12']);

        $this->actingAs($user)->get(route('reports.profit', ['from' => '2026-11-01', 'to' => '2026-11-30', 'search' => 'Альфа', 'status' => 'partially_returned', 'debt' => 'with_debt', 'result' => 'loss']))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->has('orders', 1)->where('orders.0.id', $match->id)->where('summary.revenue', 100)->where('summary.cost', 120)->where('summary.profit', -20)->where('filters.result', 'loss'));
        $this->get(route('reports.profit', ['from' => '2026-11-01', 'to' => '2026-11-30', 'search' => $other->number, 'result' => 'profit']))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->has('orders', 1)->where('orders.0.id', $other->id)->where('summary.profit', 150));
        $this->get(route('reports.profit', ['from' => '2026-11-01', 'to' => '2026-11-30', 'debt' => 'without_debt']))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->has('orders', 1));
    }

    public function test_filters_cannot_expose_another_users_sales(): void
    {
        $user = User::factory()->withAccess('applicant', ['reports'])->create(['is_active' => true]);
        $other = Order::factory()->create(['number' => 'PRIVATE', 'created_at' => '2026-11-10']);

        $this->actingAs($user)->get(route('reports.profit', ['from' => '2026-11-01', 'to' => '2026-11-30', 'search' => $other->number]))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->has('orders', 0)->where('summary.orders', 0));
        $this->from('/reports/profit')->get(route('reports.profit', ['result' => 'invalid']))->assertSessionHasErrors('result');
    }
}
