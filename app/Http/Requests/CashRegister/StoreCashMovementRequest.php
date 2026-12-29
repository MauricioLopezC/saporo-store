<?php

namespace App\Http\Requests\CashRegister;

use App\Actions\CashRegister\RecordCashMovementAction;
use App\Enums\CashMovementType;
use App\Enums\PaymentMethod;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * @phpstan-import-type RecordCashMovementInput from RecordCashMovementAction
 *
 * @phpstan-method RecordCashMovementInput validated($key = null, $default = null)
 */
class StoreCashMovementRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'type' => ['required', 'string', Rule::in(array_map(fn (CashMovementType $case): string => $case->value, CashMovementType::manualCases()))],
            'payment_method' => ['required', Rule::enum(PaymentMethod::class)],
            'amount' => ['required', 'numeric', 'gt:0'],
            'description' => ['required', 'string', 'max:255'],
        ];
    }
}
