<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreStockMovementRequest;
use App\Models\InventorySetting;
use App\Models\Product;
use App\Models\StockMovement;
use App\Services\StockService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class StockMovementController extends Controller
{
    public function index(Request $request): Response
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:255'],
            'batch' => ['nullable', 'string', 'max:100'],
            'type' => ['nullable', 'in:receipt,return,adjustment,order,writeoff'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => array_filter(['nullable', 'date_format:Y-m-d', $request->filled('from') ? 'after_or_equal:from' : null]),
        ]);
        $movements = StockMovement::query()->with(['product', 'batch', 'user', 'order:id,number'])->latest()->orderByDesc('id');
        if ($search = trim($filters['search'] ?? '')) {
            $movements->whereHas('product', fn ($query) => $query->where(fn ($query) => $query->where('name', 'like', "%{$search}%")->orWhere('sku', 'like', "%{$search}%")->orWhere('barcode', 'like', "%{$search}%")));
        }
        if (! empty($filters['batch'])) {
            $searchBatch = $filters['batch'];
            $movements->whereHas('batch', fn ($query) => $query->where(fn ($query) => $query->matchingNumber($searchBatch)->orWhere('manufacturer_number', 'like', "%{$searchBatch}%")));
        }
        if (! empty($filters['type'])) {
            $movements->where('type', $filters['type']);
        }
        if (! empty($filters['from'])) {
            $movements->whereDate('created_at', '>=', $filters['from']);
        }
        if (! empty($filters['to'])) {
            $movements->whereDate('created_at', '<=', $filters['to']);
        }

        return Inertia::render('Stock/Index', [
            'products' => Product::query()->withSum(['batches as available_quantity' => fn ($query) => $query->sellable(InventorySetting::blocksExpiredSales())], 'stock_quantity')->withMin(['batches as nearest_expiry' => fn ($query) => $query->where('stock_quantity', '>', 0)], 'expires_at')->where(fn ($query) => $query->where('is_active', true)->orWhere('stock_quantity', '>', 0))->orderBy('name')->get(['id', 'sku', 'barcode', 'name', 'unit', 'stock_quantity', 'cost_price', 'is_active']),
            'movements' => $movements->paginate(20)->withQueryString(),
            'filters' => array_merge(['search' => '', 'batch' => '', 'type' => '', 'from' => '', 'to' => ''], $filters),
        ]);
    }

    public function create(Request $request): Response
    {
        return Inertia::render('Stock/Create', [
            'initialProductId' => $request->integer('product_id') ?: null,
            'initialBatchId' => $request->integer('product_batch_id') ?: null,
            'products' => Product::query()->with(['batches' => fn ($query) => $query->orderBy('received_at')->orderBy('id')])->where(fn ($query) => $query->where('is_active', true)->orWhere('stock_quantity', '>', 0))->orderBy('name')->get(['id', 'sku', 'barcode', 'name', 'unit', 'stock_quantity', 'is_active', 'tracks_expiry']),
        ]);
    }

    public function show(StockMovement $stockMovement): Response
    {
        $stockMovement->load(['product', 'batch', 'user', 'order:id,number,created_by']);
        $order = $stockMovement->order;
        $stockMovement->unsetRelation('order');

        return Inertia::render('Stock/Show', [
            'movement' => $stockMovement,
            'order' => $order ? [
                'id' => $order->id,
                'number' => $order->number,
                'can_view' => auth()->user()->can('orders') && (auth()->user()->can('orders.all') || $order->created_by === auth()->id()),
            ] : null,
            'reversal' => StockMovement::query()->where('reversed_movement_id', $stockMovement->id)->first(['id']),
        ]);
    }

    public function store(StoreStockMovementRequest $request, StockService $stock): RedirectResponse
    {
        DB::transaction(function () use ($request, $stock): void {
            $data = $request->validated();
            $stock->move(Product::findOrFail($data['product_id']), $request->user(), $data['type'], (float) $data['quantity_change'], isset($data['purchase_unit_cost']) ? (float) $data['purchase_unit_cost'] : null, $data['note'] ?? null, null, $data['purchase_currency'] ?? null, isset($data['exchange_rate']) ? (float) $data['exchange_rate'] : null, isset($data['product_batch_id']) ? (int) $data['product_batch_id'] : null, array_intersect_key($data, array_flip(['generate_manufacturer_number', 'manufacturer_number', 'received_at', 'manufactured_at', 'expires_at'])));
        });

        return redirect()->route('stock-movements.index')->with('success', 'Движение склада сохранено.');
    }
}
