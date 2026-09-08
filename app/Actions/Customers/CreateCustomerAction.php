<?php

namespace App\Actions\Customers;

use App\Models\Customers\Customer;

class CreateCustomerAction
{
    /**
     * @param array{
     *     name: string,
     *     email: string,
     *     phone: string,
     *     address?: string|null,
     *     is_active?: bool,
     * } $data
     */
    public function handle(array $data): Customer
    {
        return Customer::create($data);
    }

    /**
     * @param array{
     *     name: string,
     *     email: string,
     *     phone: string,
     *     address?: string|null,
     *     is_active?: bool,
     * } $data
     */
    public function __invoke(array $data): Customer
    {
        return $this->handle($data);
    }
}
