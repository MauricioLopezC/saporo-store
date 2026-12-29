<?php

namespace App\Http\Requests\Purchases;

use App\Actions\Purchases\ReceivePurchaseAction;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * @phpstan-import-type ReceivePurchaseInput from ReceivePurchaseAction
 *
 * @phpstan-method ReceivePurchaseInput validated($key = null, $default = null)
 */
class ReceivePurchaseRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('receive', $this->route('purchase')) ?? false;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'invoice_number' => ['nullable', 'string', 'max:100'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'update_product_cost' => ['sometimes', 'boolean'],
        ];
    }
}
