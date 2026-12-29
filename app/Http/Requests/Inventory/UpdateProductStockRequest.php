<?php

namespace App\Http\Requests\Inventory;

use App\Actions\Inventory\UpdateProductStockAction;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * @phpstan-import-type UpdateProductStockInput from UpdateProductStockAction
 *
 * @phpstan-method UpdateProductStockInput validated($key = null, $default = null)
 */
class UpdateProductStockRequest extends FormRequest
{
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
            'stock' => ['required', 'integer', 'min:0'],
            'min_stock' => ['required', 'integer', 'min:0'],
            'location' => ['nullable', 'string', 'max:100'],
        ];
    }
}
