<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Order;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ClientManagementTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_client_can_be_created_updated_deleted_and_restored_with_audit(): void
    {
        $user = User::factory()->withAccess('administrator', [])->create(['is_active' => true]);
        $this->actingAs($user)->get(route('clients.create'))->assertOk()->assertInertia(fn (Assert $page) => $page->component('Clients/Form'));
        $this->post(route('clients.store'), ['name' => 'Навруз', 'phone' => '123', 'note' => 'Адрес'])->assertRedirect(route('clients.index'));
        $client = Client::where('name', 'Навруз')->firstOrFail();
        $this->assertDatabaseHas('activity_log', ['subject_type' => Client::class, 'subject_id' => $client->id, 'description' => 'clients.store']);
        $this->get(route('clients.edit', $client))->assertOk()->assertInertia(fn (Assert $page) => $page->where('client.id', $client->id));
        $this->put(route('clients.update', $client), ['name' => 'Новое имя', 'phone' => '456'])->assertRedirect(route('clients.index'));
        $this->assertDatabaseHas('clients', ['id' => $client->id, 'name' => 'Новое имя', 'phone' => '456']);
        $this->delete(route('clients.destroy', $client))->assertRedirect();
        $this->assertSoftDeleted($client);
        $this->assertDatabaseHas('activity_log', ['subject_type' => Client::class, 'subject_id' => $client->id, 'description' => 'clients.destroy']);
        $this->post(route('clients.restore', $client))->assertRedirect();
        $this->assertNotSoftDeleted($client);
        $this->assertDatabaseHas('activity_log', ['subject_type' => Client::class, 'subject_id' => $client->id, 'description' => 'clients.restore']);
    }

    public function test_filters_and_sales_information_are_shown(): void
    {
        $user = User::factory()->withAccess('administrator', [])->create(['is_active' => true]);
        $client = Client::factory()->create(['name' => 'Найденный клиент', 'phone' => '555']);
        Order::factory()->create(['client_id' => $client->id]);
        Client::factory()->create(['name' => 'Другой клиент']);
        $this->actingAs($user)->get(route('clients.index', ['search' => '555', 'orders' => 'with']))
            ->assertOk()->assertInertia(fn (Assert $page) => $page->where('clients.total', 1)->where('clients.data.0.id', $client->id)->where('clients.data.0.orders_count', 1));
        $client->delete();
        $this->get(route('clients.index', ['status' => 'deleted']))->assertOk()->assertInertia(fn (Assert $page) => $page->where('clients.total', 1)->where('clients.data.0.id', $client->id));
    }

    public function test_deleted_client_remains_in_order_history_but_cannot_be_used_for_new_sales(): void
    {
        $user = User::factory()->withAccess('administrator', [])->create(['is_active' => true]);
        $client = Client::factory()->create();
        $order = Order::factory()->create(['client_id' => $client->id, 'created_by' => $user->id]);
        $client->delete();
        $this->actingAs($user)->get(route('orders.show', $order))->assertOk()->assertInertia(fn (Assert $page) => $page->where('order.client.id', $client->id));
        $this->post(route('orders.store'), ['client_id' => $client->id, 'items' => []])->assertSessionHasErrors('client_id');
    }

    public function test_client_changes_require_permission_and_valid_name(): void
    {
        $user = User::factory()->withAccess('applicant', ['orders'])->create(['is_active' => true]);
        $client = Client::factory()->create();
        $this->actingAs($user)->get(route('clients.create'))->assertForbidden();
        $this->delete(route('clients.destroy', $client))->assertForbidden();
        $admin = User::factory()->withAccess('administrator', [])->create(['is_active' => true]);
        $this->actingAs($admin)->post(route('clients.store'), [])->assertSessionHasErrors('name');
    }
}
