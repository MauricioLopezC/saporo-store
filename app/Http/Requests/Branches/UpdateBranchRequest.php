<?php

namespace App\Http\Requests\Branches;

use App\Actions\Branches\UpdateBranchAction;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * @phpstan-import-type UpdateBranchInput from UpdateBranchAction
 *
 * @phpstan-method UpdateBranchInput validated($key = null, $default = null)
 */
class UpdateBranchRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('update', $this->route('branch')) ?? false;
    }

    protected function prepareForValidation(): void
    {
        $salePrefix = $this->input('sale_prefix');

        if (is_string($salePrefix)) {
            $prefix = Str::upper(trim($salePrefix));
            $this->merge([
                'sale_prefix' => $prefix !== '' ? $prefix : null,
            ]);
        }
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:100', Rule::unique('branches', 'name')->ignore($this->branch)],
            'sale_prefix' => ['nullable', 'string', 'max:10', 'regex:/^[A-Z0-9]+$/', Rule::unique('branches', 'sale_prefix')->ignore($this->branch)],
            'address' => ['required', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:20'],
            'is_active' => ['boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'sale_prefix.regex' => 'El prefijo de venta solo puede contener letras mayúsculas y números.',
        ];
    }
}
