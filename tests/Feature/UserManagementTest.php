<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class UserManagementTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_only_active_administrators_can_manage_users(): void
    {
        $target = User::factory()->create();
        $this->get('/users')->assertRedirect(route('login'));
        foreach (['applicant', 'manager', 'warehouse'] as $role) {
            $user = User::factory()->withAccess($role, [])->create(['is_active' => true]);
            $this->actingAs($user)->get('/users')->assertForbidden();
            $this->post('/users', [])->assertForbidden();
            $this->put('/users/'.$target->id, [])->assertForbidden();
        }
        $inactive = User::factory()->withAccess('administrator', [])->create(['is_active' => false]);
        $this->actingAs($inactive)->get('/users')->assertForbidden();
        $this->get('/')->assertForbidden();
    }

    public function test_administrator_can_filter_and_paginate_users(): void
    {
        $admin = User::factory()->withAccess('administrator', [])->create(['is_active' => true]);
        User::factory()->count(16)->withAccess('manager', [])->create(['name' => 'Искомый', 'is_active' => true]);
        User::factory()->withAccess('manager', [])->create(['name' => 'Искомый', 'is_active' => false]);

        $this->actingAs($admin)->get('/users?'.http_build_query(['search' => 'Искомый', 'role' => 'manager', 'status' => 'active', 'page' => 2]))
            ->assertOk()->assertInertia(fn (Assert $page) => $page->component('Users/Index')->where('users.total', 16)->where('users.current_page', 2)->has('users.data', 1));
    }

    public function test_administrator_can_create_and_update_a_user_and_audit_omits_password(): void
    {
        $admin = User::factory()->withAccess('administrator', [])->create(['is_active' => true]);
        $data = ['name' => 'Новый', 'email' => 'new@example.com', 'password' => 'secret-password', 'role' => 'manager', 'is_active' => true, 'page_permissions' => ['orders', 'clients']];
        $this->actingAs($admin)->post('/users', $data)->assertRedirect(route('users.index'));
        $user = User::where('email', 'new@example.com')->firstOrFail();
        $this->assertTrue(Hash::check('secret-password', $user->password));
        $this->assertEqualsCanonicalizing(['orders', 'clients'], $user->getDirectPermissions()->pluck('name')->all());
        $this->assertDatabaseHas('activity_log', ['causer_id' => $admin->id, 'subject_id' => $user->id, 'subject_type' => User::class, 'description' => 'users.store']);

        $this->put('/users/'.$user->id, [...$data, 'password' => '', 'role' => 'warehouse', 'is_active' => false, 'page_permissions' => ['stock']])->assertRedirect(route('users.index'));
        $user->refresh();
        $this->assertTrue($user->hasRole('warehouse'));
        $this->assertFalse($user->is_active);
        $this->assertSame(['stock'], $user->getDirectPermissions()->pluck('name')->all());
        $this->assertTrue(Hash::check('secret-password', $user->password));
        $this->assertDatabaseHas('activity_log', ['causer_id' => $admin->id, 'subject_id' => $user->id, 'description' => 'users.update']);
        $this->assertStringNotContainsString('secret-password', json_encode(DB::table('activity_log')->get(), JSON_THROW_ON_ERROR));
    }

    public function test_invalid_permissions_and_self_lockout_are_rejected(): void
    {
        $admin = User::factory()->withAccess('administrator', [])->create(['is_active' => true]);
        $data = ['name' => $admin->name, 'email' => $admin->email, 'password' => '', 'role' => 'administrator', 'is_active' => true, 'page_permissions' => ['unknown']];
        $this->actingAs($admin)->put('/users/'.$admin->id, $data)->assertSessionHasErrors('page_permissions.0');
        $this->put('/users/'.$admin->id, [...$data, 'role' => 'applicant', 'page_permissions' => []])->assertSessionHasErrors('role');
        $this->put('/users/'.$admin->id, [...$data, 'is_active' => false, 'page_permissions' => []])->assertSessionHasErrors('role');
        $this->assertTrue($admin->fresh()->hasRole('administrator'));
        $this->assertDatabaseHas('users', ['id' => $admin->id, 'is_active' => true]);
    }
}
