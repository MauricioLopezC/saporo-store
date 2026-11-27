<?php

namespace App\Data\Dashboard;

use Spatie\LaravelData\Data;

class SalesByDayData extends Data
{
    public function __construct(
        public string $fecha,
        public float $total,
    ) {}
}
