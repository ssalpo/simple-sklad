<?php

namespace Tests\Feature;

use App\Models\DebtPayment;
use App\Models\Order;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class DebtIndexTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_paid_debts_can_be_found_by_client_and_opened_with_payment_history(): void
    {
        $user = User::factory()->withAccess('administrator', [])->create(['is_active' => true]);
        $paid = Order::factory()->create(['debt_amount' => 0, 'currency' => 'TJS']);
        DebtPayment::create(['order_id' => $paid->id, 'client_id' => $paid->client_id, 'received_by' => $user->id, 'amount' => 50, 'currency' => 'TJS', 'paid_at' => '2026-11-20']);
        Order::factory()->create(['debt_amount' => 0]);
        Order::factory()->create(['debt_amount' => 100]);

        $this->actingAs($user)->get(route('debt-payments.index', ['status' => 'paid', 'search' => $paid->client->name]))
            ->assertOk()->assertInertia(fn (Assert $page) => $page->component('Debts/Index')->has('orders', 1)->where('orders.0.id', $paid->id)->where('orders.0.payments_count', 1));
        $this->get(route('debts.show', $paid))->assertOk()->assertInertia(fn (Assert $page) => $page->has('order.payments', 1));
    }

    public function test_applicant_only_sees_own_debts_and_totals(): void
    {
        $user = User::factory()->withAccess('applicant', ['debts'])->create(['is_active' => true]);
        $own = Order::factory()->create(['created_by' => $user->id, 'debt_amount' => 100, 'currency' => 'TJS']);
        Order::factory()->create(['debt_amount' => 200, 'currency' => 'TJS']);

        $this->actingAs($user)->get(route('debt-payments.index'))
            ->assertOk()->assertInertia(fn (Assert $page) => $page->has('orders', 1)->where('orders.0.id', $own->id)->where('totals.TJS', 100));
    }

    public function test_currency_and_sale_date_filter_debts(): void
    {
        $user = User::factory()->withAccess('administrator', [])->create(['is_active' => true]);
        $matching = Order::factory()->create(['debt_amount' => 20, 'currency' => 'USD', 'created_at' => '2026-11-15 12:00:00']);
        Order::factory()->create(['debt_amount' => 20, 'currency' => 'TJS', 'created_at' => '2026-11-15 12:00:00']);
        Order::factory()->create(['debt_amount' => 20, 'currency' => 'USD', 'created_at' => '2026-10-15 12:00:00']);

        $this->actingAs($user)->get(route('debt-payments.index', ['currency' => 'USD', 'from' => '2026-11-01', 'to' => '2026-11-30']))
            ->assertOk()->assertInertia(fn (Assert $page) => $page->has('orders', 1)->where('orders.0.id', $matching->id));
    }
}
