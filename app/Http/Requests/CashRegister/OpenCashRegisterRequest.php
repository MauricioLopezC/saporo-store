<?php

namespace App\Http\Requests\CashRegister;

use App\Actions\CashRegister\OpenCashRegisterAction;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * @phpstan-import-type OpenCashRegisterInput from OpenCashRegisterAction
 *
 * @phpstan-method OpenCashRegisterInput validated($key = null, $default = null)
 */
class OpenCashRegisterRequest extends FormRequest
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
            'branch_id' => ['required', 'integer', 'exists:branches,id'],
            'opening_amount' => ['required', 'numeric', 'min:0'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
