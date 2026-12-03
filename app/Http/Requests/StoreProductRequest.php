<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreProductRequest extends FormRequest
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
            'sku' => ['required', 'string', 'max:100', Rule::unique('products', 'sku')->ignore($this->route('product'))],
            'barcode' => ['nullable', 'string', 'max:100', Rule::unique('products', 'barcode')->ignore($this->route('product'))],
            'name' => ['required', 'string', 'max:255'],
            'tracks_expiry' => ['sometimes', 'boolean'],
            'unit' => ['required', 'string', 'max:20'],
            'supplier_price' => ['required', 'numeric', 'min:0'],
            'supplier_currency' => ['sometimes', 'required', 'in:USD,TJS,CNY'],
            'exchange_rate' => ['required', 'numeric', 'gt:0', function (string $attribute, mixed $value, \Closure $fail): void {
                if ($this->input('supplier_currency') === 'TJS' && is_numeric($value) && (float) $value !== 1.0) {
                    $fail('Для TJS курс должен быть равен 1.');
                }
            }],
            'cost_price' => ['required', 'numeric', 'min:0'],
            'sale_price' => ['required', 'numeric', 'min:0'],
        ];
    }

    public function messages(): array
    {
        return [
            'sku.unique' => 'Артикул уже используется, в том числе удалённым товаром. Найдите его в списке удалённых и восстановите при необходимости.',
            'barcode.unique' => 'Штрихкод уже используется, в том числе удалённым товаром. Найдите его в списке удалённых и восстановите при необходимости.',
        ];
    }
}
