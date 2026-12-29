<?php

namespace App\Data\Dashboard;

use Spatie\LaravelData\Data;

class LowStockAlertData extends Data
{
    public function __construct(
        public int $product_id,
        public int $branch_id,
        public ?int $supplier_id,
        public ?string $supplier_name,
        public string $sku,
        public string $name,
        public string $branch,
        public float $stock,
        public float $min_stock,
    ) {}
}
