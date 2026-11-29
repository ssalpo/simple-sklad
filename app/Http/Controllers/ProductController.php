<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreProductRequest;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\StockMovement;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class ProductController extends Controller
{
    public function index(Request $request): Response
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'stock' => ['nullable', 'in:available,empty'],
            'status' => ['nullable', 'in:active,archived,deleted'],
        ]);
        $search = trim($filters['search'] ?? '');
        $stock = $filters['stock'] ?? '';
        $status = $filters['status'] ?? 'active';

        $products = Product::query()
            ->when($status === 'deleted', fn (Builder $query) => $query->onlyTrashed())
            ->when($status === 'archived', fn (Builder $query) => $query->where('is_active', false))
            ->when($status === 'active', fn (Builder $query) => $query->where('is_active', true))
            ->withExists(['movements as has_movements' => fn (Builder $query) => $query->withTrashed()])
            ->withExists(['orderItems as has_order_items' => fn (Builder $query) => $query->withTrashed()])
            ->when($search !== '', fn (Builder $query) => $query->where(fn (Builder $query) => $query
                ->where('name', 'like', "%{$search}%")
                ->orWhere('sku', 'like', "%{$search}%")
                ->orWhere('barcode', 'like', "%{$search}%")))
            ->when($stock === 'available', fn (Builder $query) => $query->where('stock_quantity', '>', 0))
            ->when($stock === 'empty', fn (Builder $query) => $query->where('stock_quantity', '<=', 0))
            ->latest('id')->paginate(15)->withQueryString();

        return Inertia::render('Products/Index', ['products' => $products, 'filters' => ['search' => $search, 'stock' => $stock, 'status' => $status]]);
    }

    public function create(): Response
    {
        return Inertia::render('Products/Form');
    }

    public function store(StoreProductRequest $request): RedirectResponse
    {
        Product::create($request->validated());

        return to_route('products.index')->with('success', 'Товар добавлен.');
    }

    public function edit(Product $product): Response
    {
        return Inertia::render('Products/Form', ['product' => $product]);
    }

    public function update(StoreProductRequest $request, Product $product): RedirectResponse
    {
        $product->update($request->validated());

        return to_route('products.index')->with('success', 'Товар обновлён.');
    }

    public function destroy(Request $request, Product $product): RedirectResponse
    {
        abort_unless($request->user()->can('products.manage'), 403);
        DB::transaction(function () use ($product): void {
            $product = Product::query()->lockForUpdate()->findOrFail($product->id);
            if ((float) $product->stock_quantity !== 0.0) {
                throw ValidationException::withMessages(['product' => 'Нельзя удалить товар с остатком. Сначала скорректируйте остаток.']);
            }
            if (OrderItem::withTrashed()->where('product_id', $product->id)->exists() || StockMovement::withTrashed()->where('product_id', $product->id)->exists()) {
                throw ValidationException::withMessages(['product' => 'У товара есть история операций. Переместите его в архив.']);
            }
            $product->delete();
        });

        return back()->with('success', 'Товар удалён.');
    }

    public function archive(Request $request, Product $product): RedirectResponse
    {
        abort_unless($request->user()->can('products.manage'), 403);
        DB::transaction(function () use ($product): void {
            $product = Product::query()->lockForUpdate()->findOrFail($product->id);
            if ((float) $product->stock_quantity !== 0.0) {
                throw ValidationException::withMessages(['product' => 'Нельзя архивировать товар с остатком. Сначала скорректируйте остаток.']);
            }
            $product->update(['is_active' => false]);
        });

        return back()->with('success', 'Товар перемещён в архив.');
    }

    public function restore(Request $request, Product $product): RedirectResponse
    {
        abort_unless($request->user()->can('products.manage'), 403);
        DB::transaction(function () use ($product): void {
            $product = Product::withTrashed()->lockForUpdate()->findOrFail($product->id);
            if ($product->trashed()) {
                $product->restore();
            }
            $product->update(['is_active' => true]);
        });

        return back()->with('success', 'Товар восстановлен.');
    }
}
