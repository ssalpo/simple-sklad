<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class OrderDebtAccessTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_own_payment_permission_enables_form_and_payment_but_not_other_orders(): void
    {
        $user = User::factory()->withAccess('applicant', ['orders', 'debts.pay-own'])->create(['is_active' => true]);
        $own = Order::factory()->create(['created_by' => $user->id, 'total_amount' => 100, 'paid_amount' => 0, 'debt_amount' => 100]);
        $other = Order::factory()->create(['debt_amount' => 200]);

        $this->actingAs($user)->get(route('orders.show', $own))->assertOk()->assertInertia(fn (Assert $page) => $page->where('canPay', true));
        $this->post(route('debt-payments.store'), ['order_id' => $own->id, 'amount' => 25, 'paid_at' => '2026-11-30'])->assertRedirect();
        $this->assertSame('75.00', $own->fresh()->debt_amount);
        $this->assertDatabaseHas('debt_payments', ['order_id' => $own->id, 'received_by' => $user->id, 'amount' => 25]);
        $this->assertDatabaseHas('activity_log', ['description' => 'debt-payments.store', 'causer_id' => $user->id]);
        $this->post(route('debt-payments.store'), ['order_id' => $other->id, 'amount' => 25, 'paid_at' => '2026-11-30'])->assertForbidden();
        $this->assertSame('200.00', $other->fresh()->debt_amount);
    }

    public function test_disabling_permission_hides_form_and_rejects_payment_even_with_debt_page_access(): void
    {
        $user = User::factory()->withAccess('applicant', ['orders', 'debts', 'debts.pay-own'])->create(['is_active' => true]);
        $own = Order::factory()->create(['created_by' => $user->id, 'debt_amount' => 100]);
        $user->revokePermissionTo('debts.pay-own');

        $this->actingAs($user)->get(route('orders.show', $own))->assertOk()->assertInertia(fn (Assert $page) => $page->where('canPay', false));
        $this->post(route('debt-payments.store'), ['order_id' => $own->id, 'amount' => 25, 'paid_at' => '2026-11-30'])->assertForbidden();
        $this->assertSame('100.00', $own->fresh()->debt_amount);
        $this->assertDatabaseMissing('debt_payments', ['order_id' => $own->id]);
    }
}
