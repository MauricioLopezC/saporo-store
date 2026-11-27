<?php

namespace App\Data\Dashboard;

use Spatie\LaravelData\Data;

class SalesByCategoryData extends Data
{
    public function __construct(
        public string $name,
        public float $total,
    ) {}
}
