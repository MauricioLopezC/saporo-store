<?php

namespace App\Data\Dashboard;

use Spatie\LaravelData\Data;

class DashboardKpisData extends Data
{
    public function __construct(
        public float $ventas_hoy,
        public float $ventas_mes,
        public float $ticket_promedio,
        public int $stock_bajo_count,
    ) {}
}
