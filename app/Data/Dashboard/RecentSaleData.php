<?php

namespace App\Data\Dashboard;

use App\Enums\SaleStatus;
use Spatie\LaravelData\Data;

class RecentSaleData extends Data
{
    public function __construct(
        public int $id,
        public string $sale_number,
        public string $customer,
        public SaleStatus $status,
        public string $status_label,
        public float $total,
        public string $created_at,
    ) {}
}
