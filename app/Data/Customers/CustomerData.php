<?php

namespace App\Data\Customers;

use App\Models\Customers\Customer;
use Carbon\CarbonInterface;
use Spatie\LaravelData\Data;

class CustomerData extends Data
{
    public function __construct(
        public int $id,
        public string $name,
        public string $email,
        public string $phone,
        public ?string $address,
        public bool $is_active,
        public ?CarbonInterface $created_at,
        public ?CarbonInterface $updated_at,
    ) {}

    public static function fromModel(Customer $customer): self
    {
        return new self(
            id: $customer->id,
            name: $customer->name,
            email: $customer->email,
            phone: $customer->phone,
            address: $customer->address,
            is_active: (bool) $customer->is_active,
            created_at: $customer->created_at,
            updated_at: $customer->updated_at,
        );
    }
}
