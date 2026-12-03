<?php

namespace App\Http\Middleware;

use App\Services\ExpiryService;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            'expirySummary' => fn (): ?array => $request->user()?->can('stock') ? app(ExpiryService::class)->summary() : null,
            'flash' => [
                'success' => fn (): ?string => $request->session()->get('success'),
            ],
            'auth' => [
                'user' => fn (): ?array => $request->user() ? ['id' => $request->user()->id, 'name' => $request->user()->name, 'roles' => $request->user()->getRoleNames(), 'is_admin' => $request->user()->hasRole('administrator'), 'permissions' => collect(array_keys(config('access.permissions')))->filter(fn (string $permission): bool => ($request->user()->can($permission) || ($permission === 'debts' && $request->user()->can('debts.pay-own'))))->values()] : null,
            ],
        ];
    }
}
