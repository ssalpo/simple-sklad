<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreOrderRequest;
use App\Models\Client;
use App\Models\InventorySetting;
use App\Models\Order;
use App\Models\Product;
use App\Services\OrderService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Inertia\Inertia;
use Inertia\Response;

class OrderController extends Controller
{
    public function index(): Response
    {
        $blockExpired = InventorySetting::blocksExpiredSales();

        return Inertia::render('Orders/Index', [
            'orders' => Order::query()->with('client')->when(auth()->user()->cannot('orders.all'), fn ($query) => $query->whereBelongsTo(auth()->user(), 'creator'))->latest()->orderByDesc('id')->paginate(5)->withQueryString(),
            'clients' => Client::query()->select(['id', 'name', 'phone'])->where('is_active', true)
                ->withCount(['orders' => fn ($query) => $query->whereIn('status', ['completed', 'partially_returned'])
                    ->when(auth()->user()->cannot('orders.all'), fn ($query) => $query->whereBelongsTo(auth()->user(), 'creator'))])
                ->orderByDesc('orders_count')->orderBy('name')->orderBy('id')->get(),
            'inventoryToday' => now('Asia/Dushanbe')->toDateString(),
            'blockExpiredSales' => $blockExpired,
            'products' => Product::query()->where('is_active', true)->where('stock_quantity', '>', 0)
                ->with(['batches' => fn ($query) => $query->sellable($blockExpired)->fefo()->select(['id', 'product_id', 'number', 'expires_at', 'stock_quantity'])])
                ->orderBy('name')->get(['id', 'sku', 'barcode', 'name', 'unit', 'stock_quantity', 'sale_price', 'cost_price'])
                ->map(function (Product $product): Product {
                    $product->setAttribute('physical_quantity', $product->stock_quantity);
                    $product->stock_quantity = $product->batches->sum('stock_quantity');

                    return $product;
                })->filter(fn (Product $product): bool => (float) $product->stock_quantity > 0)->values(),
        ]);
    }

    public function history(Request $request): Response
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:255'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => array_filter(['nullable', 'date_format:Y-m-d', $request->filled('from') ? 'after_or_equal:from' : null]),
            'status' => ['nullable', 'in:completed,partially_returned,returned,cancelled'],
            'debt' => ['nullable', 'in:with_debt,without_debt'],
        ]);

        $orders = Order::query()->with(['client', 'creator', 'items.product'])->latest();

        if (auth()->user()->cannot('orders.all')) {
            $orders->whereBelongsTo(auth()->user(), 'creator');
        }

        if ($search = trim($filters['search'] ?? '')) {
            $orders->where(fn ($query) => $query->where('number', 'like', "%{$search}%")->orWhereHas('client', fn ($client) => $client->where('name', 'like', "%{$search}%")));
        }

        if (! empty($filters['from'])) {
            $orders->whereDate('created_at', '>=', $filters['from']);
        }

        if (! empty($filters['to'])) {
            $orders->whereDate('created_at', '<=', $filters['to']);
        }

        if (! empty($filters['status'])) {
            $orders->where('status', $filters['status']);
        }

        if (($filters['debt'] ?? null) === 'with_debt') {
            $orders->where('debt_amount', '>', 0);
        } elseif (($filters['debt'] ?? null) === 'without_debt') {
            $orders->where('debt_amount', '<=', 0);
        }

        return Inertia::render('Orders/History', [
            'orders' => $orders->limit(200)->get(),
            'filters' => array_merge(['search' => '', 'from' => '', 'to' => '', 'status' => '', 'debt' => ''], $filters),
        ]);
    }

    public function store(StoreOrderRequest $request, OrderService $orders): RedirectResponse
    {
        $orders->create($request->user(), $request->safe()->except('items'), $request->validated('items'));

        return back()->with('success', 'Продажа оформлена, остатки обновлены.');
    }

    public function show(Order $order): Response
    {
        abort_unless(auth()->user()->can('orders.all') || $order->created_by === auth()->id(), 403);

        $order->load(['client', 'creator', 'items.product', 'items.batchAllocations.batch', 'payments.receiver', 'movements.user', 'movements.product']);
        $reversed = $order->movements->pluck('reversed_movement_id')->filter()->all();
        foreach ($order->movements as $movement) {
            $movement->setAttribute('can_reverse', $movement->type === 'return' && $movement->return_operation_id !== null
                && ! in_array($movement->id, $reversed, true)
                && ! $movement->created_at->isFuture()
                && $movement->created_at->copy()->setTimezone('Asia/Dushanbe')->toDateString() === now('Asia/Dushanbe')->toDateString());
        }

        return Inertia::render('Orders/Show', ['order' => $order, 'canPay' => $order->canPayDebt(auth()->user())]);
    }

    public function print(Order $order): View
    {
        abort_unless(auth()->user()->can('orders.all') || $order->created_by === auth()->id(), 403);

        return view('orders.print', ['order' => $order->load(['client', 'items.product', 'creator'])]);
    }
}
