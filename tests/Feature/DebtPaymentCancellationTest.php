<?php

namespace Tests\Feature;

use App\Models\DebtPayment;
use App\Models\Order;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class DebtPaymentCancellationTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_paid_debts_page_shows_only_paid_orders_with_payments(): void
    {
        $user = User::factory()->withAccess('administrator', [])->create(['is_active' => true]);
        $order = Order::factory()->create(['debt_amount' => 0]);
        $this->payment($order, $user, 100);
        Order::factory()->create(['debt_amount' => 50]);
        Order::factory()->create(['debt_amount' => 0]);

        $this->actingAs($user)->get(route('debts.paid', ['status' => 'all', 'search' => $order->client->name]))
            ->assertOk()->assertInertia(fn (Assert $page) => $page->where('paidOnly', true)->has('orders', 1)->where('orders.0.id', $order->id));
    }

    public function test_cancelling_payment_restores_debt_and_removes_payment(): void
    {
        $user = User::factory()->withAccess('administrator', [])->create(['is_active' => true]);
        $order = Order::factory()->create(['total_amount' => 1000, 'paid_amount' => 1000, 'debt_amount' => 0]);
        $payment = $this->payment($order, $user, 300);

        $this->actingAs($user)->from(route('debts.show', $order))->delete(route('debt-payments.destroy', $payment))->assertRedirect(route('debts.show', $order));

        $this->assertSoftDeleted($payment);
        $this->assertSame('700.00', $order->fresh()->paid_amount);
        $this->assertSame('300.00', $order->fresh()->debt_amount);
    }

    public function test_cancelling_payment_recalculates_refund_after_return(): void
    {
        $user = User::factory()->withAccess('administrator', [])->create(['is_active' => true]);
        $order = Order::factory()->create(['total_amount' => 500, 'paid_amount' => 800, 'debt_amount' => 0, 'refund_due' => 300, 'status' => 'partially_returned']);
        $payment = $this->payment($order, $user, 200);

        $this->actingAs($user)->delete(route('debt-payments.destroy', $payment))->assertRedirect();

        $this->assertSame('600.00', $order->fresh()->paid_amount);
        $this->assertSame('0.00', $order->fresh()->debt_amount);
        $this->assertEquals(100, $order->fresh()->refund_due);
    }

    public function test_applicant_cannot_cancel_another_users_payment(): void
    {
        $user = User::factory()->withAccess('applicant', ['debts'])->create(['is_active' => true]);
        $order = Order::factory()->create(['paid_amount' => 1000, 'debt_amount' => 0]);
        $payment = $this->payment($order, $user, 100);

        $this->actingAs($user)->delete(route('debt-payments.destroy', $payment))->assertForbidden();

        $this->assertModelExists($payment);
        $this->assertSame('1000.00', $order->fresh()->paid_amount);
    }

    private function payment(Order $order, User $receiver, int $amount): DebtPayment
    {
        return DebtPayment::create(['order_id' => $order->id, 'client_id' => $order->client_id, 'received_by' => $receiver->id, 'amount' => $amount, 'currency' => $order->currency, 'paid_at' => '2026-11-20']);
    }
}
