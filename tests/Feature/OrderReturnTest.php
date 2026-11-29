<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Product;
use App\Models\User;
use App\Services\OrderService;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class OrderReturnTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_partial_return_then_cancel_restores_stock_and_tracks_refund(): void
    {
        $user = User::factory()->withAccess('administrator', [])->create(['is_active' => true]);
        $product = Product::factory()->create(['stock_quantity' => 10, 'cost_price' => 5]);
        $order = app(OrderService::class)->create($user, ['client_id' => Client::factory()->create()->id, 'paid_amount' => 60], [['product_id' => $product->id, 'quantity' => 4, 'unit_price' => 20]]);
        $item = $order->items()->first();

        $this->actingAs($user)->post(route('orders.returns.store', $order), ['cancel' => false, 'reason' => 'Брак', 'returns' => [['item_id' => $item->id, 'quantity' => 1]]])->assertSessionHasNoErrors();
        $this->assertSame('7.000', $product->fresh()->stock_quantity);
        $this->assertSame('60.00', $order->fresh()->total_amount);
        $this->assertSame('0.00', $order->fresh()->debt_amount);

        $this->post(route('orders.returns.store', $order), ['cancel' => true, 'reason' => 'Отмена'])->assertSessionHasNoErrors();
        $this->assertSame('10.000', $product->fresh()->stock_quantity);
        $this->assertSame('cancelled', $order->fresh()->status);
        $this->assertSame('0.00', $order->fresh()->total_amount);
        $this->assertSame(60.0, (float) $order->fresh()->refund_due);
        $this->assertSame('0.00', $item->fresh()->line_cost);

        $this->post(route('orders.returns.store', $order), ['cancel' => true, 'reason' => 'Повтор'])->assertSessionHasErrors('returns');
        $this->assertSame('10.000', $product->fresh()->stock_quantity);
    }

    public function test_excess_return_is_rejected_without_changes(): void
    {
        $user = User::factory()->withAccess('administrator', [])->create(['is_active' => true]);
        $product = Product::factory()->create(['stock_quantity' => 10]);
        $order = app(OrderService::class)->create($user, ['client_id' => Client::factory()->create()->id], [['product_id' => $product->id, 'quantity' => 2, 'unit_price' => 20]]);
        $this->actingAs($user)->post(route('orders.returns.store', $order), ['cancel' => false, 'reason' => 'Возврат', 'returns' => [['item_id' => $order->items()->first()->id, 'quantity' => 3]]])->assertSessionHasErrors('returns');
        $this->assertSame('8.000', $product->fresh()->stock_quantity);
        $this->assertSame('40.00', $order->fresh()->debt_amount);
    }

    public function test_administrator_can_reverse_a_return_once_and_restore_balances(): void
    {
        $this->travelTo(now()->setTimezone('Asia/Dushanbe')->setTime(20, 0));
        $admin = User::factory()->withAccess('administrator', [])->create(['is_active' => true]);
        $product = Product::factory()->create(['stock_quantity' => 10, 'cost_price' => 5]);
        $order = app(OrderService::class)->create($admin, ['client_id' => Client::factory()->create()->id, 'paid_amount' => 60], [['product_id' => $product->id, 'quantity' => 4, 'unit_price' => 20]]);
        $item = $order->items()->first();
        $this->actingAs($admin)->post(route('orders.returns.store', $order), ['cancel' => false, 'reason' => 'Ошибка', 'returns' => [['item_id' => $item->id, 'quantity' => 2]]])->assertSessionHasNoErrors();
        $operation = $order->movements()->where('type', 'return')->first()->return_operation_id;
        $url = route('orders.returns.reverse', [$order, $operation]);
        $this->post($url, ['reason' => 'Ошибка', 'money_confirmed' => true])->assertSessionHasNoErrors();
        $this->assertSame('6.000', $product->fresh()->stock_quantity);
        $this->assertEquals(0, $item->fresh()->returned_quantity);
        $this->assertSame('80.00', $order->fresh()->total_amount);
        $this->assertSame('20.00', $order->fresh()->debt_amount);
        $this->assertSame('completed', $order->fresh()->status);
        $this->assertDatabaseHas('stock_movements', ['order_id' => $order->id, 'type' => 'adjustment', 'return_operation_id' => $operation]);
        $this->assertDatabaseHas('activity_log', ['log_name' => 'http', 'description' => 'orders.returns.reverse']);
        $this->post($url, ['reason' => 'Повтор', 'money_confirmed' => true])->assertSessionHasErrors('return_cancellation');
        $this->assertSame('6.000', $product->fresh()->stock_quantity);
    }

    public function test_return_reversal_requires_administrator_confirmation_and_same_local_day(): void
    {
        $this->travelTo(now()->setTimezone('Asia/Dushanbe')->setTime(23, 59));
        $admin = User::factory()->withAccess('administrator', [])->create(['is_active' => true]);
        $manager = User::factory()->withAccess('manager', ['orders'])->create(['is_active' => true]);
        $product = Product::factory()->create(['stock_quantity' => 10]);
        $order = app(OrderService::class)->create($admin, ['client_id' => Client::factory()->create()->id], [['product_id' => $product->id, 'quantity' => 2, 'unit_price' => 20]]);
        $this->actingAs($admin)->post(route('orders.returns.store', $order), ['cancel' => false, 'reason' => 'Ошибка', 'returns' => [['item_id' => $order->items()->first()->id, 'quantity' => 1]]]);
        $operation = $order->movements()->where('type', 'return')->first()->return_operation_id;
        $url = route('orders.returns.reverse', [$order, $operation]);
        $this->actingAs($manager)->post($url, ['reason' => 'Ошибка', 'money_confirmed' => true])->assertForbidden();
        $this->actingAs($admin)->post($url, ['reason' => 'Ошибка'])->assertSessionHasErrors('money_confirmed');
        $this->travel(2)->minutes();
        $this->post($url, ['reason' => 'Ошибка', 'money_confirmed' => true])->assertSessionHasErrors('return_cancellation');
        $this->assertSame('9.000', $product->fresh()->stock_quantity);
    }

    public function test_return_reversal_fails_when_stock_is_insufficient(): void
    {
        $admin = User::factory()->withAccess('administrator', [])->create(['is_active' => true]);
        $product = Product::factory()->create(['stock_quantity' => 2]);
        $order = app(OrderService::class)->create($admin, ['client_id' => Client::factory()->create()->id], [['product_id' => $product->id, 'quantity' => 2, 'unit_price' => 20]]);
        $this->actingAs($admin)->post(route('orders.returns.store', $order), ['cancel' => true, 'reason' => 'Ошибка']);
        $operation = $order->movements()->where('type', 'return')->first()->return_operation_id;
        app(OrderService::class)->create($admin, ['client_id' => Client::factory()->create()->id], [['product_id' => $product->id, 'quantity' => 2, 'unit_price' => 20]]);
        $this->post(route('orders.returns.reverse', [$order, $operation]), ['reason' => 'Ошибка', 'money_confirmed' => true])->assertSessionHasErrors('items');
        $this->assertSame('cancelled', $order->fresh()->status);
        $this->assertSame('0.000', $product->fresh()->stock_quantity);
    }

    public function test_multi_item_return_is_reversed_atomically(): void
    {
        $admin = User::factory()->withAccess('administrator', [])->create(['is_active' => true]);
        $first = Product::factory()->create(['stock_quantity' => 2]);
        $second = Product::factory()->create(['stock_quantity' => 2]);
        $order = app(OrderService::class)->create($admin, ['client_id' => Client::factory()->create()->id], [
            ['product_id' => $first->id, 'quantity' => 2, 'unit_price' => 10],
            ['product_id' => $second->id, 'quantity' => 2, 'unit_price' => 20],
        ]);
        $this->actingAs($admin)->post(route('orders.returns.store', $order), ['cancel' => true, 'reason' => 'Ошибка'])->assertSessionHasNoErrors();
        $operation = $order->movements()->where('type', 'return')->first()->return_operation_id;
        app(OrderService::class)->create($admin, ['client_id' => Client::factory()->create()->id], [['product_id' => $second->id, 'quantity' => 2, 'unit_price' => 20]]);
        $url = route('orders.returns.reverse', [$order, $operation]);
        $this->post($url, ['reason' => 'Ошибка', 'money_confirmed' => true])->assertSessionHasErrors('items');
        $this->assertSame('2.000', $first->fresh()->stock_quantity);
        $this->assertSame('0.00', $order->fresh()->total_amount);
        $this->assertDatabaseMissing('stock_movements', ['order_id' => $order->id, 'type' => 'adjustment']);
    }
}
