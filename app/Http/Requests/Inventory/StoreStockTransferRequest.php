<?php

namespace App\Http\Requests\Inventory;

use App\Actions\Inventory\CreateStockTransferAction;
use App\Concerns\ValidatesUnitQuantities;
use App\Models\Inventory\StockTransfer;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * @phpstan-import-type CreateStockTransferInput from CreateStockTransferAction
 *
 * @phpstan-method CreateStockTransferInput validated($key = null, $default = null)
 */
class StoreStockTransferRequest extends FormRequest
{
    use ValidatesUnitQuantities;

    public function authorize(): bool
    {
        return $this->user()?->can('create', StockTransfer::class) ?? false;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'from_branch_id' => ['required', 'integer', 'exists:branches,id'],
            'to_branch_id' => ['required', 'integer', 'exists:branches,id', 'different:from_branch_id'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['required', 'integer', 'exists:products,id'],
            'items.*.quantity' => ['required', 'numeric', 'decimal:0,3', 'gt:0', 'max:999999999'],
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $items = $this->input('items', []);
                if (! is_array($items)) {
                    return;
                }

                $entries = [];
                foreach ($items as $index => $item) {
                    if (! is_array($item)) {
                        continue;
                    }

                    $entries["items.{$index}.quantity"] = [
                        'product_id' => $item['product_id'] ?? null,
                        'quantity' => $item['quantity'] ?? null,
                    ];
                }

                $this->validateUnitQuantities($validator, $entries);
            },
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'from_branch_id.required' => 'La sucursal de origen es obligatoria.',
            'to_branch_id.required' => 'La sucursal de destino es obligatoria.',
            'to_branch_id.different' => 'La sucursal de destino debe ser distinta a la de origen.',
            'items.required' => 'Debe agregar al menos un producto a la transferencia.',
            'items.min' => 'Debe agregar al menos un producto a la transferencia.',
            'items.*.product_id.required' => 'El producto es obligatorio.',
            'items.*.quantity.required' => 'La cantidad es obligatoria.',
            'items.*.quantity.gt' => 'La cantidad debe ser mayor a cero.',
        ];
    }
}
