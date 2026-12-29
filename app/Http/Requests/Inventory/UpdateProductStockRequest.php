<?php

namespace App\Http\Requests\Inventory;

use App\Actions\Inventory\UpdateProductStockAction;
use App\Concerns\ValidatesUnitQuantities;
use App\Models\Inventory\ProductStock;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * @phpstan-import-type UpdateProductStockInput from UpdateProductStockAction
 *
 * @phpstan-method UpdateProductStockInput validated($key = null, $default = null)
 */
class UpdateProductStockRequest extends FormRequest
{
    use ValidatesUnitQuantities;

    public function authorize(): bool
    {
        return $this->user()?->can('update', $this->route('product_stock')) ?? false;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'stock' => ['required', 'numeric', 'decimal:0,3', 'min:0', 'max:999999999'],
            'min_stock' => ['required', 'numeric', 'decimal:0,3', 'min:0', 'max:999999999'],
            'location' => ['nullable', 'string', 'max:100'],
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                /** @var ProductStock $productStock */
                $productStock = $this->route('product_stock');

                $this->validateUnitQuantities($validator, [
                    'stock' => ['product_id' => $productStock->product_id, 'quantity' => $this->input('stock')],
                    'min_stock' => ['product_id' => $productStock->product_id, 'quantity' => $this->input('min_stock')],
                ]);
            },
        ];
    }
}
