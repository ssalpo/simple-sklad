<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\Order;
use App\Models\Product;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __invoke(): Response
    {
        $user = auth()->user();
        $orders = Order::query()->when($user->cannot('orders.all'), fn ($query) => $query->whereBelongsTo($user, 'creator'));
        $monthOrders = (clone $orders)->whereBetween('created_at', [now()->startOfMonth(), now()->endOfDay()])->whereNotIn('status', ['cancelled', 'returned']);
        $profit = null;
        if ($user->canAccessPage('reports')) {
            $monthWithCost = (clone $monthOrders)->withSum('items as cost', 'line_cost')->get();
            $profit = (float) $monthWithCost->sum('total_amount') - (float) $monthWithCost->sum('cost');
        }

        return Inertia::render('Dashboard', [
            'stats' => ['products' => Product::count(), 'stock' => Product::sum('stock_quantity'), 'clients' => Client::count(), 'debts_tjs' => (clone $orders)->sum('debt_amount'), 'sales_tjs' => (clone $orders)->sum('total_amount'), 'month_sales' => (clone $monthOrders)->sum('total_amount'), 'month_orders' => (clone $monthOrders)->count(), 'month_profit' => $profit],
            'orders' => $orders->with('client')->latest()->limit(8)->get(),
        ]);
    }
}
