<?php

namespace App\Http\Requests\Customers;

use App\Actions\Customers\UpdateCustomerAction;
use App\Models\Customers\Customer;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * @phpstan-import-type UpdateCustomerInput from UpdateCustomerAction
 *
 * @phpstan-method UpdateCustomerInput validated($key = null, $default = null)
 */
class UpdateCustomerRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var Customer|null $customer */
        $customer = $this->route('customer');

        return $customer !== null && ($this->user()?->can('update', $customer) ?? false);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:100', Rule::unique('customers', 'name')->ignore($this->customer)],
            'email' => ['required', 'email', 'max:100', Rule::unique('customers', 'email')->ignore($this->customer)],
            'phone' => ['required', 'string', 'max:100'],
            'address' => ['nullable', 'string', 'max:255'],
            'is_active' => ['boolean'],
        ];
    }
}
