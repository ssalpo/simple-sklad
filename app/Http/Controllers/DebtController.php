<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreDebtPaymentRequest;
use App\Models\DebtPayment;
use App\Models\Order;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class DebtController extends Controller
{
    public function paid(Request $request): Response
    {
        return $this->index($request, true);
    }

    public function index(Request $request, bool $paidOnly = false): Response
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:255'],
            'status' => ['nullable', 'in:active,paid,all'],
            'currency' => ['nullable', 'in:TJS,USD'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => array_filter(['nullable', 'date_format:Y-m-d', $request->filled('from') ? 'after_or_equal:from' : null]),
        ]);

        $user = $request->user();
        $hasDebtPermission = $user->can('debts');
        abort_unless($hasDebtPermission || $user->can('debts.pay-own'), 403);
        $visible = Order::query();
        if (! $hasDebtPermission || $user->cannot('orders.all')) {
            $visible->whereBelongsTo($user, 'creator');
        }

        $orders = (clone $visible)->with('client')->withCount('payments')->latest();
        $status = $paidOnly ? 'paid' : ($filters['status'] ?? 'active');
        $filters['status'] = $status;
        if ($status === 'active') {
            $orders->where('debt_amount', '>', 0);
        } elseif ($status === 'paid') {
            $orders->where('debt_amount', '<=', 0)->whereHas('payments');
        } else {
            $orders->where(fn ($query) => $query->where('debt_amount', '>', 0)->orWhereHas('payments'));
        }

        if ($search = trim($filters['search'] ?? '')) {
            $orders->where(fn ($query) => $query->where('number', 'like', "%{$search}%")
                ->orWhereHas('client', fn ($client) => $client->where('name', 'like', "%{$search}%")->orWhere('phone', 'like', "%{$search}%")));
        }
        if (! empty($filters['currency'])) {
            $orders->where('currency', $filters['currency']);
        }
        if (! empty($filters['from'])) {
            $orders->whereDate('created_at', '>=', $filters['from']);
        }
        if (! empty($filters['to'])) {
            $orders->whereDate('created_at', '<=', $filters['to']);
        }

        return Inertia::render('Debts/Index', [
            'orders' => $orders->get()->each(fn (Order $order) => $order->setAttribute('can_pay', $order->canPayDebt($user))),
            'paidOnly' => $paidOnly,
            'filters' => array_merge(['search' => '', 'status' => 'active', 'currency' => '', 'from' => '', 'to' => ''], $filters),
            'totals' => ['TJS' => (clone $visible)->where('currency', 'TJS')->sum('debt_amount'), 'USD' => (clone $visible)->where('currency', 'USD')->sum('debt_amount')],
        ]);
    }

    public function destroy(Request $request, DebtPayment $payment): RedirectResponse
    {
        DB::transaction(function () use ($request, $payment): void {
            $order = Order::query()->lockForUpdate()->findOrFail($payment->order_id);
            abort_unless($request->user()->can('orders.all') || $order->created_by === $request->user()->id, 403);
            $payment = DebtPayment::query()->where('order_id', $order->id)->lockForUpdate()->findOrFail($payment->id);
            $paid = round((float) $order->paid_amount - (float) $payment->amount, 2);
            if ($paid < 0) {
                throw ValidationException::withMessages(['payment' => 'Невозможно отменить платёж: оплаченная сумма меньше суммы платежа.']);
            }

            $order->paid_amount = $paid;
            $order->debt_amount = max(0, round((float) $order->total_amount - $paid, 2));
            $order->refund_due = max(0, round($paid - (float) $order->total_amount, 2));
            $order->save();
            $payment->delete();
        }, attempts: 3);

        return back()->with('success', 'Погашение отменено, расчёты по заявке обновлены.');
    }

    public function store(StoreDebtPaymentRequest $request): RedirectResponse
    {
        DB::transaction(function () use ($request): void {
            $order = Order::query()->lockForUpdate()->findOrFail($request->integer('order_id'));
            abort_unless($order->canPayDebt($request->user()), 403);
            $amount = (float) $request->input('amount');

            if ($amount > (float) $order->debt_amount) {
                throw ValidationException::withMessages(['amount' => 'Сумма больше остатка долга.']);
            }

            DebtPayment::create(['order_id' => $order->id, 'client_id' => $order->client_id, 'received_by' => $request->user()->id, 'amount' => $amount, 'currency' => $order->currency, 'paid_at' => $request->date('paid_at'), 'note' => $request->input('note')]);
            $order->increment('paid_amount', $amount);
            $order->decrement('debt_amount', $amount);
        });

        return back()->with('success', 'Погашение долга записано.');
    }

    public function show(Order $order): Response
    {
        $user = auth()->user();
        abort_unless($order->canAccessDebt($user), 403);

        return Inertia::render('Debts/Show', [
            'order' => $order->load(['client', 'payments.receiver']),
            'canCancelPayment' => $user->can('debts') && ($user->can('orders.all') || $order->created_by === $user->id),
            'canOpenOrder' => $user->can('orders') && ($user->can('orders.all') || $order->created_by === $user->id),
            'canPay' => $order->canPayDebt($user),
        ]);
    }
}
