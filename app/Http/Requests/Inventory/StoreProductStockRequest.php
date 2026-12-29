<?php

namespace App\Http\Requests\Inventory;

use App\Actions\Inventory\UpsertProductStockAction;
use App\Models\Inventory\ProductStock;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * @phpstan-import-type UpsertProductStockInput from UpsertProductStockAction
 *
 * @phpstan-method UpsertProductStockInput validated($key = null, $default = null)
 */
class StoreProductStockRequest extends FormRequest
{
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
            'product_id' => ['required', 'integer', 'exists:products,id'],
            'branch_id' => ['required', 'integer', 'exists:branches,id'],
            'stock' => ['required', 'integer', 'min:0'],
            'min_stock' => ['required', 'integer', 'min:0'],
            'location' => ['nullable', 'string', 'max:100'],
        ];
    }
}
