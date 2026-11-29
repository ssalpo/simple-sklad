<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\Permission\Models\Role;

class RoleController extends Controller
{
    public function index(Request $request): Response
    {
        $this->authorizeAdministrator($request);
        $filters = $request->validate(['search' => ['nullable', 'string', 'max:255']]);
        $roles = Role::query()->where('guard_name', 'web')->with('permissions')->withCount('users')
            ->when($filters['search'] ?? null, fn ($query, $search) => $query->where('name', 'like', '%'.$search.'%'))
            ->orderBy('name')->orderBy('id')->paginate(15)->withQueryString();

        return Inertia::render('Roles/Index', ['roles' => $roles, 'filters' => array_merge(['search' => ''], $filters), 'permissions' => config('access.permissions'), 'roleLabels' => config('access.roles')]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorizeAdministrator($request);
        $data = $this->validatedData($request);
        $role = DB::transaction(function () use ($data): Role {
            $role = Role::create(['name' => $data['name'], 'guard_name' => 'web']);
            $role->syncPermissions($data['permissions']);

            return $role;
        });
        $request->route()->setParameter('role', $role);

        return redirect()->route('roles.index');
    }

    public function update(Request $request, Role $role): RedirectResponse
    {
        $this->authorizeAdministrator($request);
        abort_unless($role->guard_name === 'web', 404);
        $data = $this->validatedData($request, $role);
        if (array_key_exists($role->name, config('access.roles')) && $data['name'] !== $role->name) {
            return back()->withErrors(['name' => 'Системную роль нельзя переименовать.']);
        }
        if ($role->name === 'administrator') {
            return back()->withErrors(['name' => 'Роль администратора имеет полный доступ и не редактируется.']);
        }
        DB::transaction(function () use ($role, $data): void {
            $role->update(['name' => $data['name']]);
            $role->syncPermissions($data['permissions']);
        });

        return redirect()->route('roles.index');
    }

    public function destroy(Request $request, Role $role): RedirectResponse
    {
        $this->authorizeAdministrator($request);
        abort_unless($role->guard_name === 'web', 404);
        if (array_key_exists($role->name, config('access.roles')) || $role->users()->exists()) {
            return back()->withErrors(['role' => 'Нельзя удалить системную роль или роль, назначенную пользователям.']);
        }
        $role->delete();

        return redirect()->route('roles.index');
    }

    private function authorizeAdministrator(Request $request): void
    {
        abort_unless($request->user()?->is_active && $request->user()->hasRole('administrator'), 403);
    }

    /** @return array<string, mixed> */
    private function validatedData(Request $request, ?Role $role = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:100', Rule::unique('roles')->where('guard_name', 'web')->ignore($role)],
            'permissions' => ['present', 'array'],
            'permissions.*' => ['string', 'distinct', Rule::in(array_keys(config('access.permissions')))],
        ]);
    }
}
