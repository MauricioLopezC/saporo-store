<?php

namespace App\Http\Requests\CashRegister;

use App\Actions\CashRegister\CloseCashRegisterAction;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * @phpstan-import-type CloseCashRegisterInput from CloseCashRegisterAction
 *
 * @phpstan-method CloseCashRegisterInput validated($key = null, $default = null)
 */
class CloseCashRegisterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('close', $this->route('cashRegister')) ?? false;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'actual_closing_amount' => ['required', 'numeric', 'min:0'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
