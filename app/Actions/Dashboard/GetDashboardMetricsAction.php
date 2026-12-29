<?php

namespace App\Actions\Dashboard;

use App\Data\Dashboard\DashboardKpisData;
use App\Data\Dashboard\DashboardMetricsData;
use App\Data\Dashboard\LowStockAlertData;
use App\Data\Dashboard\RecentSaleData;
use App\Data\Dashboard\SalesByCategoryData;
use App\Data\Dashboard\SalesByDayData;
use App\Data\Dashboard\TopProductData;
use App\Enums\SaleStatus;
use App\Models\Inventory\ProductStock;
use App\Models\Sales\Sale;
use App\Models\Sales\SaleItem;
use Illuminate\Support\Collection;
use stdClass;

class GetDashboardMetricsAction
{
    public function handle(): DashboardMetricsData
    {
        return new DashboardMetricsData(
            kpis: $this->getKpis(),
            ventas_por_dia: $this->getSalesByDay(),
            top_productos: $this->getTopProducts(),
            ventas_por_categoria: $this->getSalesByCategory(),
            ultimas_ventas: $this->getRecentSales(),
            alertas_stock: $this->getLowStockAlerts(),
        );
    }

    public function __invoke(): DashboardMetricsData
    {
        return $this->handle();
    }

    public function getKpis(): DashboardKpisData
    {
        $mesActual = now()->month;
        $anioActual = now()->year;

        $ventasMes = Sale::completed()
            ->whereMonth('created_at', $mesActual)
            ->whereYear('created_at', $anioActual)
            ->sum('total');

        $cantidadVentasMes = Sale::completed()
            ->whereMonth('created_at', $mesActual)
            ->whereYear('created_at', $anioActual)
            ->count();

        return new DashboardKpisData(
            ventas_hoy: (float) Sale::completed()->whereDate('created_at', today())->sum('total'),
            ventas_mes: (float) $ventasMes,
            ticket_promedio: $cantidadVentasMes > 0 ? round($ventasMes / $cantidadVentasMes, 2) : 0,
            stock_bajo_count: ProductStock::whereHas('product')->whereColumn('stock', '<=', 'min_stock')->count(),
        );
    }

    /**
     * @return array<int, SalesByDayData>
     */
    public function getSalesByDay(): array
    {
        /** @var Collection<int, stdClass&object{fecha: string, total: float|int|string}> $rows */
        $rows = Sale::completed()
            ->where('created_at', '>=', now()->subDays(29)->startOfDay())
            ->selectRaw('DATE(created_at) as fecha, SUM(total) as total')
            ->groupBy('fecha')
            ->orderBy('fecha')
            ->toBase()
            ->get();

        return $rows
            ->map(fn (stdClass $row): SalesByDayData => new SalesByDayData(
                fecha: $row->fecha,
                total: (float) $row->total,
            ))
            ->all();
    }

    /**
     * @return array<int, TopProductData>
     */
    public function getTopProducts(): array
    {
        /** @var Collection<int, stdClass&object{name: string, total_vendido: float|int|string, total_facturado: float|int|string}> $rows */
        $rows = SaleItem::query()
            ->join('sales', 'sale_items.sale_id', '=', 'sales.id')
            ->join('products', 'sale_items.product_id', '=', 'products.id')
            ->where('sales.status', SaleStatus::Completed)
            ->whereMonth('sales.created_at', now()->month)
            ->whereYear('sales.created_at', now()->year)
            ->whereNull('sales.deleted_at')
            ->selectRaw('products.name, SUM(sale_items.quantity) as total_vendido, SUM(sale_items.subtotal) as total_facturado')
            ->groupBy('products.id', 'products.name')
            ->orderByDesc('total_vendido')
            ->limit(5)
            ->toBase()
            ->get();

        return $rows
            ->map(fn (stdClass $row): TopProductData => new TopProductData(
                name: $row->name,
                total_vendido: (float) $row->total_vendido,
                total_facturado: (float) $row->total_facturado,
            ))
            ->all();
    }

    /**
     * @return array<int, SalesByCategoryData>
     */
    public function getSalesByCategory(): array
    {
        /** @var Collection<int, stdClass&object{name: string, total: float|int|string}> $rows */
        $rows = SaleItem::query()
            ->join('sales', 'sale_items.sale_id', '=', 'sales.id')
            ->join('products', 'sale_items.product_id', '=', 'products.id')
            ->join('categories', 'products.category_id', '=', 'categories.id')
            ->where('sales.status', SaleStatus::Completed)
            ->whereMonth('sales.created_at', now()->month)
            ->whereYear('sales.created_at', now()->year)
            ->whereNull('sales.deleted_at')
            ->selectRaw('categories.name, SUM(sale_items.subtotal) as total')
            ->groupBy('categories.id', 'categories.name')
            ->orderByDesc('total')
            ->toBase()
            ->get();

        return $rows
            ->map(fn (stdClass $row): SalesByCategoryData => new SalesByCategoryData(
                name: $row->name,
                total: (float) $row->total,
            ))
            ->all();
    }

    /**
     * @return array<int, RecentSaleData>
     */
    public function getRecentSales(): array
    {
        return Sale::with('customer:id,name')
            ->latest()
            ->limit(5)
            ->get(['id', 'sale_number', 'customer_id', 'status', 'total', 'created_at'])
            ->map(fn (Sale $sale): RecentSaleData => new RecentSaleData(
                id: $sale->id,
                sale_number: $sale->sale_number,
                customer: $sale->customer->name ?? 'Consumidor final',
                status: $sale->status,
                status_label: $sale->status->label(),
                total: (float) $sale->total,
                created_at: $sale->created_at?->toISOString() ?? '',
            ))
            ->all();
    }

    /**
     * @return array<int, LowStockAlertData>
     */
    public function getLowStockAlerts(): array
    {
        return ProductStock::with('product:id,name,sku,supplier_id', 'product.supplier:id,name', 'branch:id,name')
            ->whereHas('product')
            ->whereColumn('stock', '<=', 'min_stock')
            ->orderByRaw('(stock - min_stock) ASC')
            ->limit(10)
            ->get()
            ->map(fn (ProductStock $s): ?LowStockAlertData => $s->product === null || $s->branch === null ? null : new LowStockAlertData(
                product_id: $s->product_id,
                branch_id: $s->branch_id,
                supplier_id: $s->product->supplier_id,
                supplier_name: $s->product->supplier?->name,
                sku: $s->product->sku,
                name: $s->product->name,
                branch: $s->branch->name,
                stock: (float) $s->stock,
                min_stock: (float) $s->min_stock,
            ))
            ->whereNotNull()
            ->values()
            ->all();
    }
}
