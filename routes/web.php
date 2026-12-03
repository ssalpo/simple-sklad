<?php

use App\Http\Controllers\ActivityLogController;
use App\Http\Controllers\AuthenticatedSessionController;
use App\Http\Controllers\ClientController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DebtController;
use App\Http\Controllers\InventorySettingController;
use App\Http\Controllers\OrderController;
use App\Http\Controllers\OrderReturnController;
use App\Http\Controllers\ProductBatchController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\RoleController;
use App\Http\Controllers\StockMovementController;
use App\Http\Controllers\UserController;
use App\Http\Middleware\EnsureUserIsActive;
use Illuminate\Support\Facades\Route;

Route::get('/login', [AuthenticatedSessionController::class, 'create'])->middleware('guest')->name('login');
Route::post('/login', [AuthenticatedSessionController::class, 'store'])->middleware('guest')->name('login.store');
Route::middleware(['auth', EnsureUserIsActive::class])->group(function (): void {
    Route::resource('roles', RoleController::class)->only(['index', 'store', 'update', 'destroy']);
    Route::resource('users', UserController::class)->only(['index', 'store', 'update']);
    Route::get('/activity-log', [ActivityLogController::class, 'index'])->name('activity-log.index');
    Route::get('/activity-log/{activity}', [ActivityLogController::class, 'show'])->name('activity-log.show');
    Route::get('/', DashboardController::class)->name('dashboard');
    Route::resource('products', ProductController::class)->only(['index', 'create', 'store', 'edit', 'update', 'destroy'])->middleware('page:products');
    Route::post('/products/{product}/archive', [ProductController::class, 'archive'])->middleware('page:products')->name('products.archive');
    Route::post('/products/{product}/restore', [ProductController::class, 'restore'])->withTrashed()->middleware('page:products')->name('products.restore');
    Route::post('clients/{client}/restore', [ClientController::class, 'restore'])->withTrashed()->name('clients.restore')->middleware('page:clients');
    Route::resource('clients', ClientController::class)->except(['show'])->middleware('page:clients');
    Route::resource('orders', OrderController::class)->only(['index', 'store'])->middleware('page:orders');
    Route::get('/orders/history', [OrderController::class, 'history'])->middleware('page:orders')->name('orders.history');
    Route::get('/orders/{order}', [OrderController::class, 'show'])->middleware('page:orders')->name('orders.show');
    Route::post('/orders/{order}/returns', [OrderReturnController::class, 'store'])->middleware('page:orders')->name('orders.returns.store');
    Route::post('/orders/{order}/returns/{operation}/reverse', [OrderReturnController::class, 'reverse'])->middleware('page:orders')->name('orders.returns.reverse');
    Route::get('/orders/{order}/print', [OrderController::class, 'print'])->middleware('page:orders')->name('orders.print');
    Route::resource('product-batches', ProductBatchController::class)->only(['index', 'show'])->middleware('page:stock');
    Route::put('/inventory-settings', [InventorySettingController::class, 'update'])->name('inventory-settings.update');
    Route::resource('stock-movements', StockMovementController::class)->only(['index', 'create', 'store', 'show'])->middleware('page:stock');
    Route::resource('debt-payments', DebtController::class)->only(['index', 'store']);
    Route::get('/paid-debts', [DebtController::class, 'paid'])->name('debts.paid');
    Route::delete('/debt-payments/{payment}', [DebtController::class, 'destroy'])->middleware('page:debts')->name('debt-payments.destroy');
    Route::get('/debts/{order}', [DebtController::class, 'show'])->name('debts.show');
    Route::get('/reports/profit', ReportController::class)->middleware('page:reports')->name('reports.profit');
    Route::post('/logout', [AuthenticatedSessionController::class, 'destroy'])->name('logout');
});
