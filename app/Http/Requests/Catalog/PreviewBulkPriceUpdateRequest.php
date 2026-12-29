<?php

namespace App\Http\Requests\Catalog;

use App\Actions\Catalog\PreviewBulkPriceUpdateAction;
use App\Models\Catalog\Product;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * @phpstan-import-type PreviewBulkPriceUpdateInput from PreviewBulkPriceUpdateAction
 *
 * @phpstan-method PreviewBulkPriceUpdateInput validated($key = null, $default = null)
 */
class PreviewBulkPriceUpdateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('bulkUpdatePrices', Product::class) ?? false;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'supplier_id' => ['nullable', 'integer', 'exists:suppliers,id'],
            'category_id' => ['nullable', 'integer', 'exists:categories,id'],
            'product_ids' => ['nullable', 'array'],
            'product_ids.*' => ['integer', 'exists:products,id'],
            'percentage' => ['required', 'numeric', 'min:-99', 'max:1000', 'not_in:0'],
            'apply_to' => ['required', 'string', Rule::in(['price', 'cost', 'both'])],
            'rounding' => ['required', 'string', Rule::in(['none', 'nearest_10', 'nearest_100', 'ceil_10', 'ceil_100'])],
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $hasTarget = $this->filled('supplier_id')
                    || $this->filled('category_id')
                    || (is_array($this->input('product_ids')) && count($this->input('product_ids')) > 0);

                if (! $hasTarget) {
                    $validator->errors()->add(
                        'supplier_id',
                        'Seleccioná al menos un proveedor, una categoría o productos específicos.',
                    );
                }

                if ($this->filled('percentage') && is_numeric($this->input('percentage')) && (float) $this->input('percentage') === 0.0) {
                    $validator->errors()->add(
                        'percentage',
                        'El porcentaje debe ser distinto de cero.',
                    );
                }
            },
        ];
    }
}
