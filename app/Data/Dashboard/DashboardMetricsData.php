<?php

namespace App\Data\Dashboard;

use Spatie\LaravelData\Data;

class DashboardMetricsData extends Data
{
    /**
     * @param  array<int, SalesByDayData>  $ventas_por_dia
     * @param  array<int, TopProductData>  $top_productos
     * @param  array<int, SalesByCategoryData>  $ventas_por_categoria
     * @param  array<int, RecentSaleData>  $ultimas_ventas
     * @param  array<int, LowStockAlertData>  $alertas_stock
     */
    public function __construct(
        public DashboardKpisData $kpis,
        /** @var array<int, SalesByDayData> */
        public array $ventas_por_dia,
        /** @var array<int, TopProductData> */
        public array $top_productos,
        /** @var array<int, SalesByCategoryData> */
        public array $ventas_por_categoria,
        /** @var array<int, RecentSaleData> */
        public array $ultimas_ventas,
        /** @var array<int, LowStockAlertData> */
        public array $alertas_stock,
    ) {}
}
