<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreClientRequest;
use App\Models\Client;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ClientController extends Controller
{
    public function index(Request $request): Response
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:255'],
            'status' => ['nullable', 'in:active,deleted'],
            'orders' => ['nullable', 'in:with,without'],
        ]);
        $filters = array_merge(['search' => '', 'status' => 'active', 'orders' => ''], array_filter($filters, fn ($value) => $value !== null));
        $clients = Client::query()->withCount('orders')->withMax('orders', 'created_at');

        if ($filters['status'] === 'deleted') {
            $clients->onlyTrashed();
        }
        if ($search = trim($filters['search'])) {
            $clients->where(fn ($query) => $query->where('name', 'like', "%{$search}%")->orWhere('phone', 'like', "%{$search}%"));
        }
        if ($filters['orders'] === 'with') {
            $clients->has('orders');
        } elseif ($filters['orders'] === 'without') {
            $clients->doesntHave('orders');
        }

        return Inertia::render('Clients/Index', ['clients' => $clients->latest()->paginate(15)->withQueryString(), 'filters' => $filters]);
    }

    public function create(): Response
    {
        return Inertia::render('Clients/Form');
    }

    public function store(StoreClientRequest $request): RedirectResponse
    {
        $client = Client::create($request->validated());
        $request->route()->setParameter('client', $client);

        return redirect()->route('clients.index')->with('success', 'Клиент добавлен.');
    }

    public function edit(Client $client): Response
    {
        return Inertia::render('Clients/Form', ['client' => $client]);
    }

    public function update(StoreClientRequest $request, Client $client): RedirectResponse
    {
        $client->update($request->validated());

        return redirect()->route('clients.index')->with('success', 'Данные клиента обновлены.');
    }

    public function destroy(Client $client): RedirectResponse
    {
        $client->delete();

        return back()->with('success', 'Клиент удалён.');
    }

    public function restore(Client $client): RedirectResponse
    {
        $client->restore();

        return back()->with('success', 'Клиент восстановлен.');
    }
}
