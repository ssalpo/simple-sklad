<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class PermissionSeeder extends Seeder
{
    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        foreach (array_keys(config('access.permissions')) as $permission) {
            Permission::findOrCreate($permission, 'web');
        }
        $roles = [
            'administrator' => [],
            'manager' => ['clients', 'orders', 'debts', 'reports', 'orders.all'],
            'warehouse' => ['products', 'stock', 'orders.all'],
            'applicant' => ['clients', 'orders'],
        ];
        foreach ($roles as $name => $permissions) {
            Role::findOrCreate($name, 'web')->syncPermissions($permissions);
        }
    }
}
