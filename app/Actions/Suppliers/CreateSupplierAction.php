<?php

namespace App\Actions\Suppliers;

use App\Models\Suppliers\Supplier;

/**
 * @phpstan-type CreateSupplierInput array{
 *     name: string,
 *     contact_name?: string|null,
 *     email?: string|null,
 *     phone?: string|null,
 *     address?: string|null,
 *     is_active?: bool|int|string,
 * }
 */
class CreateSupplierAction
{
    /**
     * @param  CreateSupplierInput  $data
     */
    public function handle(array $data): Supplier
    {
        return Supplier::create($data);
    }

    /**
     * @param  CreateSupplierInput  $data
     */
    public function __invoke(array $data): Supplier
    {
        return $this->handle($data);
    }
}
