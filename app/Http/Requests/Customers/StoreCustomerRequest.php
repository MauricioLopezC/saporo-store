<?php

namespace App\Http\Requests\Customers;

use App\Actions\Customers\CreateCustomerAction;
use App\Models\Customers\Customer;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * @phpstan-import-type CreateCustomerInput from CreateCustomerAction
 *
 * @phpstan-method CreateCustomerInput validated($key = null, $default = null)
 */
class StoreCustomerRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', Customer::class) ?? false;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:100', 'unique:customers,name'],
            'email' => ['required', 'email', 'max:100', 'unique:customers,email'],
            'phone' => ['required', 'string', 'max:100'],
            'address' => ['nullable', 'string', 'max:255'],
            'is_active' => ['boolean'],
        ];
    }
}
