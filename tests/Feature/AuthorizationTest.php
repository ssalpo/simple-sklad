<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class AuthorizationTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_client_page_requires_authentication(): void
    {
        $response = $this->get('/clients');

        $response->assertRedirect(route('login'));
    }

    public function test_login_page_renders_for_guests(): void
    {
        $this->get('/login')->assertOk();
    }

    public function test_user_without_page_permission_cannot_open_products(): void
    {
        $user = User::factory()->withAccess('applicant', ['clients'])->create(['is_active' => true]);

        $this->actingAs($user)->get('/products')->assertForbidden();
    }

    public function test_user_with_page_permission_can_open_products(): void
    {
        $user = User::factory()->withAccess('applicant', ['products'])->create(['is_active' => true]);

        $this->actingAs($user)->get('/products')->assertOk();
    }

    public function test_administrator_can_create_a_product(): void
    {
        $user = User::factory()->withAccess('administrator', [])->create(['is_active' => true]);

        $this->actingAs($user)->post('/products', [
            'sku' => 'SKU-003', 'name' => 'Новый товар', 'unit' => 'шт',
            'supplier_price' => 2.5, 'exchange_rate' => 10.5, 'cost_price' => 26.25, 'sale_price' => 30,
        ])->assertRedirect();

        $this->assertDatabaseHas('products', ['sku' => 'SKU-003', 'name' => 'Новый товар']);
    }

    public function test_product_barcode_is_saved_and_must_be_unique(): void
    {
        $user = User::factory()->withAccess('administrator', [])->create(['is_active' => true]);
        $data = [
            'sku' => 'SKU-BARCODE', 'barcode' => '0012345678905', 'name' => 'Товар', 'unit' => 'шт',
            'supplier_price' => 2, 'exchange_rate' => 10, 'cost_price' => 20, 'sale_price' => 30,
        ];

        $this->actingAs($user)->post('/products', $data)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('products', ['sku' => 'SKU-BARCODE', 'barcode' => '0012345678905']);

        $data['sku'] = 'SKU-OTHER';
        $this->post('/products', $data)->assertSessionHasErrors('barcode');
        $this->assertDatabaseMissing('products', ['sku' => 'SKU-OTHER']);
    }

    public function test_user_with_orders_permission_can_open_sales_history(): void
    {
        $user = User::factory()->withAccess('manager', ['orders'])->create(['is_active' => true]);

        $this->actingAs($user)->get('/orders/history')->assertOk();
    }

    public function test_administrator_can_open_order_details(): void
    {
        $user = User::factory()->withAccess('administrator', [])->create(['is_active' => true]);
        $order = Order::factory()->create();

        $this->actingAs($user)->get("/orders/{$order->id}")->assertOk();
    }

    public function test_debt_card_is_available_to_administrator(): void
    {
        $user = User::factory()->withAccess('administrator', [])->create(['is_active' => true]);
        $order = Order::factory()->create();

        $this->actingAs($user)->get(route('debts.show', $order))->assertOk();
    }

    public function test_debt_payment_updates_balance_and_history(): void
    {
        $user = User::factory()->withAccess('administrator', [])->create(['is_active' => true]);
        $order = Order::factory()->create(['total_amount' => 1000, 'paid_amount' => 200, 'debt_amount' => 800]);

        $this->actingAs($user)->from(route('orders.show', $order))->post(route('debt-payments.store'), ['order_id' => $order->id, 'amount' => 300, 'paid_at' => '2026-11-27'])->assertRedirect(route('orders.show', $order));

        $this->assertSame('500.00', $order->fresh()->debt_amount);
        $this->assertSame('500.00', $order->fresh()->paid_amount);
        $this->assertDatabaseHas('debt_payments', ['order_id' => $order->id, 'amount' => 300, 'received_by' => $user->id]);
    }

    public function test_payment_above_debt_leaves_balance_unchanged(): void
    {
        $user = User::factory()->withAccess('administrator', [])->create(['is_active' => true]);
        $order = Order::factory()->create(['debt_amount' => 100]);

        $this->actingAs($user)->post(route('debt-payments.store'), ['order_id' => $order->id, 'amount' => 101, 'paid_at' => '2026-11-27'])->assertSessionHasErrors(['amount' => 'Сумма больше остатка долга.']);

        $this->assertSame('100.00', $order->fresh()->debt_amount);
        $this->assertDatabaseCount('debt_payments', 0);
    }

    public function test_user_without_debt_permission_cannot_pay(): void
    {
        $user = User::factory()->withAccess('applicant', ['orders'])->create();

        $this->actingAs($user)->post(route('debt-payments.store'), [])->assertForbidden();
    }
}
