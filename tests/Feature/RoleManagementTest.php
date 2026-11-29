<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class RoleManagementTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_only_administrators_can_manage_roles(): void
    {
        $this->get('/roles')->assertRedirect(route('login'));
        $user = User::factory()->withAccess('manager')->create(['is_active' => true]);
        $role = Role::findByName('applicant');
        $this->actingAs($user)->get('/roles')->assertForbidden();
        $this->post('/roles', [])->assertForbidden();
        $this->put('/roles/'.$role->id, [])->assertForbidden();
        $this->delete('/roles/'.$role->id)->assertForbidden();
    }

    public function test_role_permissions_are_inherited_and_changes_apply_to_existing_users(): void
    {
        $admin = User::factory()->withAccess('administrator')->create(['is_active' => true]);
        $this->actingAs($admin)->post('/roles', ['name' => 'Кассир', 'permissions' => ['clients']])->assertRedirect(route('roles.index'));
        $role = Role::findByName('Кассир');
        $user = User::factory()->create(['is_active' => true]);
        $user->assignRole($role);
        $this->actingAs($user)->get('/clients')->assertOk();
        $this->get('/products')->assertForbidden();
        $this->actingAs($admin)->put('/roles/'.$role->id, ['name' => 'Кассир', 'permissions' => ['products']])->assertRedirect(route('roles.index'));
        $user = $user->fresh();
        $this->actingAs($user)->get('/clients')->assertForbidden();
        $this->get('/products')->assertOk();
        $this->assertDatabaseHas('activity_log', ['causer_id' => $admin->id, 'subject_id' => $role->id, 'subject_type' => Role::class, 'description' => 'roles.store']);
        $this->assertDatabaseHas('activity_log', ['causer_id' => $admin->id, 'subject_id' => $role->id, 'description' => 'roles.update']);
    }

    public function test_protected_and_assigned_roles_cannot_be_deleted(): void
    {
        $admin = User::factory()->withAccess('administrator')->create(['is_active' => true]);
        $role = Role::create(['name' => 'Кассир', 'guard_name' => 'web']);
        $user = User::factory()->create();
        $user->assignRole($role);
        $this->actingAs($admin)->delete('/roles/'.$role->id)->assertSessionHasErrors('role');
        $system = Role::findByName('administrator');
        $this->delete('/roles/'.$system->id)->assertSessionHasErrors('role');
        $this->put('/roles/'.$system->id, ['name' => 'administrator', 'permissions' => []])->assertSessionHasErrors('name');
        $user->removeRole($role);
        $this->delete('/roles/'.$role->id)->assertRedirect(route('roles.index'));
        $this->assertDatabaseMissing('roles', ['id' => $role->id]);
    }

    public function test_role_list_filters_and_rejects_invalid_permissions(): void
    {
        $admin = User::factory()->withAccess('administrator')->create(['is_active' => true]);
        Role::create(['name' => 'Кассир', 'guard_name' => 'web']);
        $this->actingAs($admin)->get('/roles?'.http_build_query(['search' => 'Кассир']))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Roles/Index')->where('roles.total', 1));
        $this->post('/roles', ['name' => 'Новая', 'permissions' => ['unknown']])->assertSessionHasErrors('permissions.0');
        $this->assertDatabaseMissing('roles', ['name' => 'Новая']);
    }
}
