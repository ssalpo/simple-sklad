<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class SyncPermissionsTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_sync_adds_and_removes_web_permissions_without_changing_other_guards_or_current_assignments(): void
    {
        Permission::query()->count();
        config(['access.permissions' => ['existing' => 'Existing', 'new' => 'New']]);
        Permission::findOrCreate('existing', 'web');
        Permission::findOrCreate('obsolete', 'web');
        Permission::findOrCreate('external', 'api');
        $role = Role::findOrCreate('custom-role', 'web');
        $role->givePermissionTo('existing', 'obsolete');
        $user = User::factory()->create();
        $user->assignRole($role);
        $user->givePermissionTo('obsolete');

        $this->artisan('access:sync-permissions')->assertSuccessful();
        $this->artisan('access:sync-permissions')->assertSuccessful();

        $this->assertDatabaseHas('permissions', ['name' => 'new', 'guard_name' => 'web']);
        $this->assertDatabaseHas('permissions', ['name' => 'external', 'guard_name' => 'api']);
        $this->assertDatabaseMissing('permissions', ['name' => 'obsolete', 'guard_name' => 'web']);
        $this->assertTrue($user->fresh()->hasPermissionTo('existing'));
        $this->assertFalse($user->fresh()->hasPermissionTo('new'));
        $this->assertDatabaseCount('model_has_permissions', 0);
        $this->assertDatabaseHas('activity_log', ['log_name' => 'access', 'description' => 'permissions.synchronized']);
    }

    public function test_rename_merges_existing_assignments_and_can_be_repeated(): void
    {
        Permission::query()->count();
        config(['access.permissions' => ['new' => 'New'], 'access.permission_renames' => ['old' => 'new']]);
        Permission::findOrCreate('old', 'web');
        Permission::findOrCreate('new', 'web');
        $role = Role::findOrCreate('custom-role', 'web');
        $role->givePermissionTo('old', 'new');
        $user = User::factory()->create();
        $user->givePermissionTo('old');

        $this->artisan('access:sync-permissions')->assertSuccessful();
        $this->artisan('access:sync-permissions')->assertSuccessful();

        $this->assertDatabaseMissing('permissions', ['name' => 'old', 'guard_name' => 'web']);
        $this->assertTrue($role->fresh()->hasPermissionTo('new'));
        $this->assertTrue($user->fresh()->hasDirectPermission('new'));
        $this->assertDatabaseCount('role_has_permissions', 1);
    }

    public function test_invalid_rename_fails_without_changing_permissions(): void
    {
        Permission::query()->count();
        config(['access.permissions' => ['current' => 'Current'], 'access.permission_renames' => ['old' => 'missing']]);
        Permission::findOrCreate('old', 'web');

        $this->artisan('access:sync-permissions')->assertFailed();

        $this->assertDatabaseHas('permissions', ['name' => 'old', 'guard_name' => 'web']);
        $this->assertDatabaseMissing('permissions', ['name' => 'current', 'guard_name' => 'web']);
    }
}
