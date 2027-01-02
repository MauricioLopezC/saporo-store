<?php

namespace App\Http\Requests\Inventory;

use App\Actions\Inventory\ApplyStockMovementAction;
use App\Concerns\ValidatesUnitQuantities;
use App\Enums\StockMovementReason;
use App\Enums\StockMovementType;
use App\Models\Inventory\ProductStock;
use App\Models\Inventory\StockMovement;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * @phpstan-import-type ApplyStockMovementInput from ApplyStockMovementAction
 *
 * @phpstan-method ApplyStockMovementInput validated($key = null, $default = null)
 */
class StoreStockMovementRequest extends FormRequest
{
    use ValidatesUnitQuantities;

    public function authorize(): bool
    {
        $user = $this->user();
        if ($user === null || ! $user->can('create', StockMovement::class)) {
            return false;
        }

        $type = StockMovementType::tryFrom($this->string('type')->toString());
        if ($type !== null && $type->allowsManualCreation()) {
            return $user->can('createType', [StockMovement::class, $type]);
        }

        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $type = StockMovementType::tryFrom($this->string('type')->toString());
        $allowedReasonCodes = $type !== null && $type->allowsManualCreation()
            ? array_column(StockMovementReason::forMovementType($type), 'value')
            : array_column(StockMovementReason::cases(), 'value');

        $reasonCode = $this->input('reason_code');
        $reasonRules = $reasonCode === StockMovementReason::Other->value
            ? ['required', 'string', 'max:255']
            : ['nullable', 'string', 'max:255'];

        return [
            'product_id' => ['required', 'integer', 'exists:products,id'],
            'branch_id' => ['required', 'integer', 'exists:branches,id'],
            'type' => ['required', 'string', Rule::in([
                StockMovementType::In->value,
                StockMovementType::Out->value,
                StockMovementType::Adjustment->value,
            ])],
            'reason_code' => ['required', 'string', Rule::in($allowedReasonCodes)],
            'quantity' => [
                'required',
                'numeric',
                function (string $attribute, mixed $value, Closure $fail): void {
                    if (! is_numeric($value)) {
                        return;
                    }

                    $qty = (float) $value;

                    if ($qty == 0.0) {
                        $fail('La cantidad no puede ser cero.');

                        return;
                    }

                    $typeValue = $this->input('type');

                    if ($typeValue === StockMovementType::In->value && $qty < 0) {
                        $fail('La cantidad para una entrada debe ser positiva.');

                        return;
                    }

                    if ($typeValue === StockMovementType::Out->value && $qty < 0) {
                        $fail('La cantidad para una salida debe ser positiva.');

                        return;
                    }

                    if (in_array($typeValue, [StockMovementType::Out->value, StockMovementType::Adjustment->value], true)) {
                        $stock = ProductStock::query()
                            ->where('product_id', $this->input('product_id'))
                            ->where('branch_id', $this->input('branch_id'))
                            ->first();

                        if ($stock === null) {
                            $fail('No existe registro de stock para este producto en la sucursal seleccionada.');

                            return;
                        }

                        $available = (float) $stock->stock;
                        $delta = $typeValue === StockMovementType::Out->value ? -abs($qty) : $qty;

                        if (round($available + $delta, 3) < 0) {
                            $fail("Stock insuficiente. Disponible: {$available}");
                        }
                    }
                },
            ],
            'reason' => $reasonRules,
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
                    'quantity' => ['product_id' => $this->input('product_id'), 'quantity' => $this->input('quantity')],
                ]);
            },
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'product_id.required' => 'El producto es obligatorio.',
            'branch_id.required' => 'La sucursal es obligatoria.',
            'type.required' => 'El tipo de movimiento es obligatorio.',
            'reason_code.required' => 'El motivo es obligatorio.',
            'reason_code.in' => 'El motivo seleccionado no es válido para este tipo de movimiento.',
            'quantity.required' => 'La cantidad es obligatoria.',
            'reason.required' => 'El detalle es obligatorio cuando el motivo es "Otro".',
        ];
    }
}
