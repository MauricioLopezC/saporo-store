<?php

namespace App\Http\Requests\Catalog;

use App\Actions\Catalog\ApplyBulkPriceUpdateAction;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * @phpstan-import-type ApplyBulkPriceUpdateInput from ApplyBulkPriceUpdateAction
 *
 * @phpstan-method ApplyBulkPriceUpdateInput validated($key = null, $default = null)
 */
class ApplyBulkPriceUpdateRequest extends PreviewBulkPriceUpdateRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'reason' => ['nullable', 'string', 'max:255'],
        ];
    }
}
