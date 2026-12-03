<?php

namespace App\Http\Controllers;

use App\Models\InventorySetting;
use App\Models\Product;
use App\Models\ProductBatch;
use App\Services\ExpiryService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ProductBatchController extends Controller
{
    public function index(Request $request, ExpiryService $expiry): Response
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'product_id' => ['nullable', 'integer', 'exists:products,id'],
            'status' => ['nullable', 'in:expired,critical,soon,healthy,undated,attention'],
            'stock' => ['nullable', 'in:positive,empty,all'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', ...($request->filled('from') ? ['after_or_equal:from'] : [])],
        ]);
        $query = ProductBatch::query()->with('product');
        if ($search = trim($filters['search'] ?? '')) {
            $query->where(fn (Builder $query): Builder => $query->matchingNumber($search)->orWhere('manufacturer_number', 'like', "%{$search}%")
                ->orWhereHas('product', fn (Builder $query): Builder => $query->where(fn (Builder $query): Builder => $query->where('name', 'like', "%{$search}%")->orWhere('sku', 'like', "%{$search}%")->orWhere('barcode', 'like', "%{$search}%"))));
        }
        $query->when(! empty($filters['product_id']), fn (Builder $query): Builder => $query->where('product_id', $filters['product_id']));
        $stock = $filters['stock'] ?? 'positive';
        $query->when($stock === 'positive', fn (Builder $query): Builder => $query->where('stock_quantity', '>', 0))
            ->when($stock === 'empty', fn (Builder $query): Builder => $query->where('stock_quantity', '<=', 0));
        $expiry->filter($query, $filters['status'] ?? '');
        $query->when(! empty($filters['from']), fn (Builder $query): Builder => $query->where('expires_at', '>=', $filters['from']))
            ->when(! empty($filters['to']), fn (Builder $query): Builder => $query->where('expires_at', '<=', $filters['to']));

        return Inertia::render('Stock/Batches', [
            'batches' => $query->fefo()->paginate(20)->withQueryString()->through(fn (ProductBatch $batch): ProductBatch => $expiry->describe($batch)),
            'products' => Product::withTrashed()->orderBy('name')->get(['id', 'name', 'sku']),
            'filters' => array_merge(['search' => '', 'product_id' => '', 'status' => '', 'stock' => 'positive', 'from' => '', 'to' => ''], $filters),
            'blockExpiredSales' => InventorySetting::blocksExpiredSales(),
        ]);
    }

    public function show(ProductBatch $productBatch, ExpiryService $expiry): Response
    {
        return Inertia::render('Stock/BatchShow', [
            'batch' => $expiry->describe($productBatch->load('product')),
            'movements' => $productBatch->movements()->with('user')->latest()->orderByDesc('id')->paginate(20)->withQueryString(),
            'blockExpiredSales' => InventorySetting::blocksExpiredSales(),
        ]);
    }
}
