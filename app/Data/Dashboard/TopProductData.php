<?php

namespace App\Data\Dashboard;

use Spatie\LaravelData\Data;

class TopProductData extends Data
{
    public function __construct(
        public string $name,
        public float $total_vendido,
        public float $total_facturado,
    ) {}
}
