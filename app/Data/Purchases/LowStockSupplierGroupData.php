<?php

namespace App\Data\Purchases;

use Spatie\LaravelData\Data;

class LowStockSupplierGroupData extends Data
{
    public function __construct(
        public int $branch_id,
        public string $branch_name,
        public int $supplier_id,
        public string $supplier_name,
        public int $items_count,
    ) {}
}
