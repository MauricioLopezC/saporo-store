<?php

namespace App\Actions\Customers;

use App\Models\Customers\Customer;

/**
 * @phpstan-type CreateCustomerInput array{
 *     name: string,
 *     email: string,
 *     phone: string,
 *     address?: string|null,
 *     is_active?: bool|int|string,
 * }
 */
class CreateCustomerAction
{
    /**
     * @param  CreateCustomerInput  $data
     */
    public function handle(array $data): Customer
    {
        return Customer::create($data);
    }

    /**
     * @param  CreateCustomerInput  $data
     */
    public function __invoke(array $data): Customer
    {
        return $this->handle($data);
    }
}
