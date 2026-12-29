<?php

namespace App\Http\Requests\Catalog;

use App\Actions\Catalog\UpdateCategoryAction;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * @phpstan-import-type UpdateCategoryInput from UpdateCategoryAction
 *
 * @phpstan-method UpdateCategoryInput validated($key = null, $default = null)
 */
class UpdateCategoryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('update', $this->route('category')) ?? false;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:100', Rule::unique('categories', 'name')->ignore($this->category)],
            'description' => ['nullable', 'string'],
            'is_active' => ['boolean'],
        ];
    }
}
