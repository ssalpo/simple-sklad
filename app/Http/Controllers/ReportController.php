<?php

namespace App\Http\Controllers;

use App\Models\Order;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;

class ReportController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:255'],
            'status' => ['nullable', 'in:completed,partially_returned'],
            'debt' => ['nullable', 'in:with_debt,without_debt'],
            'result' => ['nullable', 'in:profit,loss,zero'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);
        $from = Carbon::parse($filters['from'] ?? now()->startOfMonth())->startOfDay();
        $to = Carbon::parse($filters['to'] ?? now())->endOfDay();
        $orders = Order::query()
            ->when($request->user()->cannot('orders.all'), fn ($query) => $query->whereBelongsTo($request->user(), 'creator'))
            ->whereBetween('created_at', [$from, $to])
            ->whereNotIn('status', ['cancelled', 'returned'])
            ->when(trim($filters['search'] ?? ''), fn ($query, $search) => $query->where(fn ($query) => $query->where('number', 'like', "%{$search}%")->orWhereHas('client', fn ($client) => $client->where('name', 'like', "%{$search}%"))))
            ->when($filters['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
            ->when(($filters['debt'] ?? null) === 'with_debt', fn ($query) => $query->where('debt_amount', '>', 0))
            ->when(($filters['debt'] ?? null) === 'without_debt', fn ($query) => $query->where('debt_amount', '<=', 0))
            ->withSum('items as cost', 'line_cost')
            ->latest()->orderByDesc('id')->get()
            ->filter(function (Order $order) use ($filters): bool {
                $profit = round((float) $order->total_amount - (float) $order->cost, 2);

                return match ($filters['result'] ?? null) {
                    'profit' => $profit > 0,
                    'loss' => $profit < 0,
                    'zero' => $profit == 0,
                    default => true,
                };
            })->values();
        $revenue = (float) $orders->sum('total_amount');
        $cost = (float) $orders->sum('cost');

        return Inertia::render('Reports/Profit', [
            'filters' => ['from' => $from->toDateString(), 'to' => $to->toDateString(), 'search' => $filters['search'] ?? '', 'status' => $filters['status'] ?? '', 'debt' => $filters['debt'] ?? '', 'result' => $filters['result'] ?? ''],
            'summary' => ['orders' => $orders->count(), 'revenue' => $revenue, 'cost' => $cost, 'profit' => $revenue - $cost, 'debt' => (float) $orders->sum('debt_amount')],
            'orders' => $orders->map(fn (Order $order): array => ['id' => $order->id, 'number' => $order->number, 'date' => $order->created_at->toDateString(), 'status' => $order->status, 'revenue' => $order->total_amount, 'cost' => (float) $order->cost, 'profit' => (float) $order->total_amount - (float) $order->cost]),
        ]);
    }
}
