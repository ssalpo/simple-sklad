<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Services\OrderReturnService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class OrderReturnController extends Controller
{
    public function store(Request $request, Order $order, OrderReturnService $service): RedirectResponse
    {
        abort_unless($request->user()->can('orders.all') || $order->created_by === $request->user()->id, 403);
        $data = $request->validate([
            'cancel' => ['required', 'boolean'],
            'reason' => ['required', 'string', 'max:2000'],
            'returns' => ['required_if:cancel,false', 'array'],
            'returns.*.item_id' => ['required', 'integer', 'distinct'],
            'returns.*.batches' => ['sometimes', 'array'],
            'returns.*.batches.*.allocation_id' => ['required', 'integer'],
            'returns.*.batches.*.quantity' => ['required', 'numeric', 'gt:0', 'decimal:0,3'],
            'returns.*.quantity' => ['required', 'numeric', 'gt:0', 'decimal:0,3'],
        ]);
        if (! $data['cancel'] && empty($data['returns'])) {
            throw ValidationException::withMessages(['returns' => 'Выберите товары для возврата.']);
        }
        $service->handle($order, $request->user(), $data['returns'] ?? [], (bool) $data['cancel'], $data['reason']);

        return back()->with('success', 'Возврат проведён. Остатки и долг пересчитаны.');
    }

    public function reverse(Request $request, Order $order, string $operation, OrderReturnService $service): RedirectResponse
    {
        abort_unless($request->user()->hasRole('administrator'), 403);
        $data = $request->validate([
            'reason' => ['required', 'string', 'max:2000'],
            'money_confirmed' => ['accepted'],
        ]);
        $service->reverse($order, $request->user(), $operation, $data['reason']);

        return back()->with('success', 'Возврат отменён. Остатки и сумма заявки пересчитаны.');
    }
}
