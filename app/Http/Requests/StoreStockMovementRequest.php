<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreStockMovementRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'product_id' => ['required', Rule::exists('products', 'id')->whereNull('deleted_at')],
            'type' => ['required', 'in:receipt,return,adjustment'],
            'quantity_change' => ['required', 'numeric', 'not_in:0'],
            'purchase_unit_cost' => ['nullable', 'numeric', 'min:0'],
            'purchase_currency' => ['required_with:purchase_unit_cost', 'nullable', 'in:USD,TJS,CNY'],
            'exchange_rate' => ['required_with:purchase_unit_cost', 'nullable', 'numeric', 'gt:0', function (string $attribute, mixed $value, \Closure $fail): void {
                if ($this->input('purchase_currency') === 'TJS' && is_numeric($value) && (float) $value !== 1.0) {
                    $fail('Для TJS курс должен быть равен 1.');
                }
            }],
            'note' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
