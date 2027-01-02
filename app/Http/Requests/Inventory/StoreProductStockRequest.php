<?php

namespace App\Http\Requests\Inventory;

use App\Actions\Inventory\UpsertProductStockAction;
use App\Concerns\ValidatesUnitQuantities;
use App\Models\Inventory\ProductStock;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * @phpstan-import-type UpsertProductStockInput from UpsertProductStockAction
 *
 * @phpstan-method UpsertProductStockInput validated($key = null, $default = null)
 */
class StoreProductStockRequest extends FormRequest
{
    use ValidatesUnitQuantities;

    public function authorize(): bool
    {
        return $this->user()?->can('create', ProductStock::class) ?? false;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'product_id' => [
                'required',
                'integer',
                'exists:products,id',
                Rule::unique('product_stock', 'product_id')
                    ->where('branch_id', $this->integer('branch_id')),
            ],
            'branch_id' => ['required', 'integer', 'exists:branches,id'],
            'stock' => ['required', 'numeric', 'decimal:0,3', 'min:0', 'max:999999999'],
            'min_stock' => ['required', 'numeric', 'decimal:0,3', 'min:0', 'max:999999999'],
            'location' => ['nullable', 'string', 'max:100'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'product_id.unique' => 'Este producto ya tiene stock configurado en esta sucursal. Configurá su stock mínimo o registrá un movimiento de stock.',
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $this->validateUnitQuantities($validator, [
                    'stock' => ['product_id' => $this->input('product_id'), 'quantity' => $this->input('stock')],
                    'min_stock' => ['product_id' => $this->input('product_id'), 'quantity' => $this->input('min_stock')],
                ]);
            },
        ];
    }
}
