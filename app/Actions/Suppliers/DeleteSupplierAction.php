<?php

namespace App\Actions\Suppliers;

use App\Models\Suppliers\Supplier;

class DeleteSupplierAction
{
    public function handle(Supplier $supplier): bool
    {
        return (bool) $supplier->delete();
    }

    public function __invoke(Supplier $supplier): bool
    {
        return $this->handle($supplier);
    }
}
