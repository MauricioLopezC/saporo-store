<?php

namespace App\Http\Requests\Purchases;

use App\Actions\Purchases\CreatePurchaseAction;
use App\Concerns\ValidatesUnitQuantities;
use App\Enums\PurchaseStatus;
use App\Models\Purchases\Purchase;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * @phpstan-import-type CreatePurchaseInput from CreatePurchaseAction
 *
 * @phpstan-method CreatePurchaseInput validated($key = null, $default = null)
 */
class StorePurchaseRequest extends FormRequest
{
    use ValidatesUnitQuantities;

    public function authorize(): bool
    {
        return $this->user()?->can('create', Purchase::class) ?? false;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'branch_id' => ['required', 'integer', 'exists:branches,id'],
            'supplier_id' => ['required', 'integer', 'exists:suppliers,id'],
            'status' => ['sometimes', Rule::in([PurchaseStatus::Draft->value, PurchaseStatus::Ordered->value])],
            'invoice_number' => ['nullable', 'string', 'max:100'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['required', 'integer', 'exists:products,id'],
            'items.*.quantity' => ['required', 'numeric', 'gt:0'],
            'items.*.unit_cost' => ['required', 'numeric', 'min:0'],
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $this->validateItemUnitQuantities($validator);
            },
        ];
    }

    public function messages(): array
    {
        return [
            'branch_id.required' => 'Seleccioná una sucursal.',
            'supplier_id.required' => 'Seleccioná un proveedor.',
            'items.required' => 'Agregá al menos un producto a la compra.',
            'items.min' => 'Agregá al menos un producto a la compra.',
            'items.*.quantity.gt' => 'La cantidad debe ser mayor a 0.',
            'items.*.unit_cost.min' => 'El costo unitario no puede ser negativo.',
        ];
    }
}
