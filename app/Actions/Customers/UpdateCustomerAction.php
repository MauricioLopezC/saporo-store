<?php

namespace App\Actions\Customers;

use App\Models\Customers\Customer;

class UpdateCustomerAction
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
    public function handle(Customer $customer, array $data): Customer
    {
        $customer->update($data);

        return $customer;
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
    public function __invoke(Customer $customer, array $data): Customer
    {
        return $this->handle($customer, $data);
    }
}
