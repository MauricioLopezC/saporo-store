<?php

namespace App\Actions\Suppliers;

use App\Models\Suppliers\Supplier;

class UpdateSupplierAction
{
    /**
     * @param array{
     *     name: string,
     *     contact_name?: string|null,
     *     email?: string|null,
     *     phone?: string|null,
     *     address?: string|null,
     *     is_active?: bool,
     * } $data
     */
    public function handle(Supplier $supplier, array $data): Supplier
    {
        $supplier->update($data);

        return $supplier;
    }

    /**
     * @param array{
     *     name: string,
     *     contact_name?: string|null,
     *     email?: string|null,
     *     phone?: string|null,
     *     address?: string|null,
     *     is_active?: bool,
     * } $data
     */
    public function __invoke(Supplier $supplier, array $data): Supplier
    {
        return $this->handle($supplier, $data);
    }
}
