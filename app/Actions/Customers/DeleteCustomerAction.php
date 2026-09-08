<?php

namespace App\Actions\Customers;

use App\Models\Customers\Customer;

class DeleteCustomerAction
{
    public function handle(Customer $customer): bool
    {
        return (bool) $customer->delete();
    }

    public function __invoke(Customer $customer): bool
    {
        return $this->handle($customer);
    }
}
