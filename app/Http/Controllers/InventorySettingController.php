<?php

namespace App\Http\Controllers;

use App\Models\InventorySetting;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class InventorySettingController extends Controller
{
    public function update(Request $request): RedirectResponse
    {
        abort_unless($request->user()->hasRole('administrator'), 403);
        $data = $request->validate(['block_expired_sales' => ['required', 'boolean']]);
        DB::transaction(function () use ($request, $data): void {
            $setting = InventorySetting::query()->whereKey(1)->lockForUpdate()->sole();
            $previous = $setting->block_expired_sales;
            $setting->update($data);
            activity('inventory')->causedBy($request->user())->performedOn($setting)->withProperties(['previous' => $previous, 'block_expired_sales' => $setting->block_expired_sales, 'result' => 'success'])->log('inventory.expired_sales_setting_updated');
        });

        return back()->with('success', 'Настройка продажи просрочки сохранена.');
    }
}
