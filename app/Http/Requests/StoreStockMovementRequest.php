<?php

namespace App\Http\Requests;

use App\Models\Product;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreStockMovementRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $receipt = $this->input('type') === 'receipt';

        return [
            'product_id' => ['required', Rule::exists('products', 'id')->whereNull('deleted_at')],
            'product_batch_id' => ['exclude_if:type,receipt', 'nullable', 'integer', Rule::exists('product_batches', 'id')->where('product_id', $this->input('product_id'))],
            'type' => ['required', 'in:receipt,return,adjustment,writeoff'],
            'quantity_change' => ['required', 'numeric', 'decimal:0,3', 'not_in:0', Rule::when(in_array($this->input('type'), ['receipt', 'return'], true), ['gt:0']), Rule::when($this->input('type') === 'writeoff', ['lt:0'])],
            'generate_manufacturer_number' => ['exclude_unless:type,receipt', 'sometimes', 'boolean'],
            'manufacturer_number' => ['exclude_unless:type,receipt', 'nullable', 'string', 'max:100'],
            'received_at' => ['exclude_unless:type,receipt', 'nullable', 'date_format:Y-m-d', 'before_or_equal:'.now('Asia/Dushanbe')->toDateString()],
            'manufactured_at' => ['exclude_unless:type,receipt', 'nullable', 'date_format:Y-m-d', 'before_or_equal:'.($this->input('received_at') ?: now('Asia/Dushanbe')->toDateString())],
            'expires_at' => ['exclude_unless:type,receipt', Rule::requiredIf(fn (): bool => $receipt && (bool) Product::query()->whereKey($this->input('product_id'))->value('tracks_expiry')), 'nullable', 'date_format:Y-m-d', Rule::when($this->filled('manufactured_at'), ['after_or_equal:manufactured_at'])],
            'purchase_unit_cost' => ['exclude_unless:type,receipt', 'nullable', 'numeric', 'min:0'],
            'purchase_currency' => ['exclude_unless:type,receipt', 'required_with:purchase_unit_cost', 'nullable', 'in:USD,TJS,CNY'],
            'exchange_rate' => ['exclude_unless:type,receipt', 'required_with:purchase_unit_cost', 'nullable', 'numeric', 'gt:0', function (string $attribute, mixed $value, \Closure $fail): void {
                if ($this->input('purchase_currency') === 'TJS' && is_numeric($value) && (float) $value !== 1.0) {
                    $fail('Для TJS курс должен быть равен 1.');
                }
            }],
            'note' => [Rule::requiredIf($this->input('type') === 'writeoff'), 'nullable', 'string', 'max:2000'],
        ];
    }
}
