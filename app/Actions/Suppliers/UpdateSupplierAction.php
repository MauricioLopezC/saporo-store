<?php

namespace App\Actions\Suppliers;

use App\Models\Suppliers\Supplier;

/**
 * @phpstan-type UpdateSupplierInput array{
 *     name: string,
 *     contact_name?: string|null,
 *     email?: string|null,
 *     phone?: string|null,
 *     address?: string|null,
 *     is_active?: bool|int|string,
 * }
 */
class UpdateSupplierAction
{
    /**
     * @param  UpdateSupplierInput  $data
     */
    public function handle(Supplier $supplier, array $data): Supplier
    {
        $supplier->update($data);

        return $supplier;
    }

    /**
     * @param  UpdateSupplierInput  $data
     */
    public function __invoke(Supplier $supplier, array $data): Supplier
    {
        return $this->handle($supplier, $data);
    }
}
