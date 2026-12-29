<?php

namespace App\Actions\Purchases;

use App\Data\Purchases\LowStockSupplierGroupData;
use App\Models\Inventory\ProductStock;

class GetLowStockReplenishmentGroupsAction
{
    /**
     * @return array<int, LowStockSupplierGroupData>
     */
    public function handle(?int $branchId = null): array
    {
        return ProductStock::query()
            ->join('products', 'product_stock.product_id', '=', 'products.id')
            ->join('suppliers', 'products.supplier_id', '=', 'suppliers.id')
            ->join('branches', 'product_stock.branch_id', '=', 'branches.id')
            ->whereColumn('product_stock.stock', '<=', 'product_stock.min_stock')
            ->where('products.is_active', true)
            ->whereNull('products.deleted_at')
            ->where('suppliers.is_active', true)
            ->whereNull('suppliers.deleted_at')
            ->where('branches.is_active', true)
            ->when($branchId !== null, fn ($q) => $q->where('product_stock.branch_id', $branchId))
            ->selectRaw('
                product_stock.branch_id,
                branches.name as branch_name,
                products.supplier_id,
                suppliers.name as supplier_name,
                COUNT(DISTINCT product_stock.product_id) as items_count
            ')
            ->groupBy('product_stock.branch_id', 'branches.name', 'products.supplier_id', 'suppliers.name')
            ->orderByDesc('items_count')
            ->orderBy('suppliers.name')
            ->get()
            ->map(fn ($row): LowStockSupplierGroupData => new LowStockSupplierGroupData(
                branch_id: (int) $row->branch_id,
                branch_name: (string) $row->branch_name,
                supplier_id: (int) $row->supplier_id,
                supplier_name: (string) $row->supplier_name,
                items_count: (int) $row->items_count,
            ))
            ->all();
    }

    /**
     * @return array<int, LowStockSupplierGroupData>
     */
    public function __invoke(?int $branchId = null): array
    {
        return $this->handle($branchId);
    }
}
