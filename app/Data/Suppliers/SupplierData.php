<?php

namespace App\Data\Suppliers;

use App\Models\Suppliers\Supplier;
use Spatie\LaravelData\Data;

class SupplierData extends Data
{
    public function __construct(
        public int $id,
        public string $name,
        public ?string $contact_name,
        public ?string $email,
        public ?string $phone,
        public ?string $address,
        public bool $is_active,
    ) {}

    public static function fromModel(Supplier $supplier): self
    {
        return new self(
            id: $supplier->id,
            name: $supplier->name,
            contact_name: $supplier->contact_name,
            email: $supplier->email,
            phone: $supplier->phone,
            address: $supplier->address,
            is_active: (bool) $supplier->is_active,
        );
    }
}
