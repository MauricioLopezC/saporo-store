<?php

namespace App\Data\Dashboard;

use Spatie\LaravelData\Data;

class LowStockAlertData extends Data
{
    public function __construct(
        public string $sku,
        public string $name,
        public string $branch,
        public float $stock,
        public float $min_stock,
    ) {}
}
