<?php

namespace App\Actions\Purchases;

use App\Data\Purchases\LowStockSupplierGroupData;
use App\Models\Inventory\ProductStock;
use Illuminate\Support\Collection;
use stdClass;

class GetLowStockReplenishmentGroupsAction
{
    /**
     * @return array<int, LowStockSupplierGroupData>
     */
    public function handle(?int $branchId = null): array
    {
        /** @var Collection<int, stdClass&object{branch_id: int, branch_name: string, supplier_id: int, supplier_name: string, items_count: int}> $rows */
        $rows = ProductStock::query()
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
            ->toBase()
            ->get();

        return $rows
            ->map(fn (stdClass $row): LowStockSupplierGroupData => new LowStockSupplierGroupData(
                branch_id: $row->branch_id,
                branch_name: $row->branch_name,
                supplier_id: $row->supplier_id,
                supplier_name: $row->supplier_name,
                items_count: $row->items_count,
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
