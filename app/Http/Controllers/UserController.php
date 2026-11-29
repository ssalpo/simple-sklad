<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\Permission\Models\Role;

class UserController extends Controller
{
    public function index(Request $request): Response
    {
        $this->authorizeAdministrator($request);
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:255'],
            'role' => ['nullable', 'string', Rule::exists('roles', 'name')->where('guard_name', 'web')],
            'status' => ['nullable', Rule::in(['active', 'inactive'])],
        ]);
        $users = User::query()->with(['roles', 'permissions'])
            ->when($filters['search'] ?? null, fn ($query, $search) => $query->where(fn ($query) => $query->where('name', 'like', '%'.$search.'%')->orWhere('email', 'like', '%'.$search.'%')))
            ->when($filters['role'] ?? null, fn ($query, $role) => $query->role($role))
            ->when($filters['status'] ?? null, fn ($query, $status) => $query->where('is_active', $status === 'active'))
            ->orderBy('name')->orderBy('id')->paginate(15)->withQueryString()
            ->through(fn (User $user): array => [
                'id' => $user->id, 'name' => $user->name, 'email' => $user->email,
                'is_active' => $user->is_active, 'role' => $user->roles->first()?->name,
                'page_permissions' => $user->permissions->pluck('name'),
            ]);

        return Inertia::render('Users/Index', [
            'users' => $users,
            'roles' => Role::where('guard_name', 'web')->orderBy('name')->pluck('name'),
            'permissions' => config('access.permissions'),
            'filters' => array_merge(['search' => '', 'role' => '', 'status' => ''], $filters),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorizeAdministrator($request);
        $data = $this->validatedData($request);
        $user = DB::transaction(function () use ($data): User {
            $user = User::create(collect($data)->except(['role', 'page_permissions'])->all());
            $user->syncRoles([$data['role']]);
            $user->syncPermissions($data['page_permissions']);

            return $user;
        });
        $request->route()->setParameter('user', $user);

        return redirect()->route('users.index');
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        $this->authorizeAdministrator($request);
        $data = $this->validatedData($request, $user);
        if ($user->is($request->user()) && ($data['role'] !== 'administrator' || ! $data['is_active'])) {
            return back()->withErrors(['role' => 'Нельзя отключить свою учётную запись или снять с себя роль администратора.']);
        }
        DB::transaction(function () use ($user, $data): void {
            $attributes = collect($data)->except(['role', 'page_permissions'])->all();
            if (empty($attributes['password'])) {
                unset($attributes['password']);
            }
            $user->update($attributes);
            $user->syncRoles([$data['role']]);
            $user->syncPermissions($data['page_permissions']);
        });

        return redirect()->route('users.index');
    }

    private function authorizeAdministrator(Request $request): void
    {
        abort_unless($request->user()?->is_active && $request->user()->hasRole('administrator'), 403);
    }

    /** @return array<string, mixed> */
    private function validatedData(Request $request, ?User $user = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users')->ignore($user)],
            'password' => [$user ? 'nullable' : 'required', 'string', 'min:8', 'max:255'],
            'role' => ['required', 'string', Rule::exists('roles', 'name')->where('guard_name', 'web')],
            'is_active' => ['required', 'boolean'],
            'page_permissions' => ['present', 'array'],
            'page_permissions.*' => ['string', 'distinct', Rule::in(array_keys(config('access.permissions')))],
        ]);
    }
}
