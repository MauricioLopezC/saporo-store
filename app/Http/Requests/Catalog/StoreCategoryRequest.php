<?php

namespace App\Http\Requests\Catalog;

use App\Actions\Catalog\CreateCategoryAction;
use App\Models\Catalog\Category;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * @phpstan-import-type CreateCategoryInput from CreateCategoryAction
 *
 * @phpstan-method CreateCategoryInput validated($key = null, $default = null)
 */
class StoreCategoryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', Category::class) ?? false;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:100', 'unique:categories,name'],
            'description' => ['nullable', 'string'],
            'is_active' => ['boolean'],
        ];
    }
}
