<?php

use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    public function up(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        foreach (array_keys(config('access.permissions')) as $permission) {
            Permission::findOrCreate($permission, 'web');
        }
        foreach (array_keys(config('access.roles')) as $role) {
            Role::findOrCreate($role, 'web');
        }
        DB::table('users')->orderBy('id')->get()->each(function ($row): void {
            $user = User::withTrashed()->findOrFail($row->id);
            $role = Role::findOrCreate($row->role, 'web');
            $user->assignRole($role);
            $permissions = array_intersect(json_decode($row->page_permissions ?? '[]', true) ?: [], array_keys(config('access.permissions')));
            if (! in_array($row->role, ['administrator', 'applicant'], true)) {
                $permissions[] = 'orders.all';
            }
            $user->syncPermissions($permissions);
        });
        Schema::table('users', function (Blueprint $table): void {
            $table->dropIndex(['role']);
        });
        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn(['role', 'page_permissions']);
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->string('role', 30)->default('applicant')->index();
            $table->json('page_permissions')->nullable();
        });
        User::withTrashed()->with(['roles', 'permissions'])->get()->each(function (User $user): void {
            DB::table('users')->where('id', $user->id)->update([
                'role' => $user->roles->first()?->name ?? 'applicant',
                'page_permissions' => json_encode($user->getAllPermissions()->pluck('name')->intersect(['products', 'clients', 'orders', 'stock', 'debts', 'reports'])->values()->all()),
            ]);
        });
    }
};
