<?php

namespace App\Actions\Inventory;

use App\Models\Inventory\ProductStock;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

class GetProductStockOverviewAction
{
    /**
     * @param array{
     *     search?: string|null,
     *     branch_id?: int|null,
     *     low_stock?: bool,
     * } $filters
     * @return Builder<ProductStock>
     */
    public function buildQuery(array $filters = []): Builder
    {
        $search = trim((string) ($filters['search'] ?? ''));
        $branchId = isset($filters['branch_id']) && $filters['branch_id'] !== '' ? (int) $filters['branch_id'] : null;
        $lowStock = (bool) ($filters['low_stock'] ?? false);

        return ProductStock::query()
            ->with('product:id,name,sku', 'branch:id,name')
            ->whereHas('product')
            ->when($search !== '', fn ($q) => $q->where(
                fn ($sub) => $sub->whereHas(
                    'product',
                    fn ($pq) => $pq->where('name', 'like', "%{$search}%")
                        ->orWhere('sku', 'like', "%{$search}%")
                )->orWhere('location', 'like', "%{$search}%")
            ))
            ->when($branchId !== null, fn ($q) => $q->where('branch_id', $branchId))
            ->when($lowStock, fn ($q) => $q->whereColumn('stock', '<=', 'min_stock'))
            ->orderBy('branch_id');
    }

    /**
     * @param array{
     *     search?: string|null,
     *     branch_id?: int|null,
     *     low_stock?: bool,
     * } $filters
     * @return Collection<int, ProductStock>
     */
    public function handle(array $filters = [], int $limit = 50): Collection
    {
        return $this->buildQuery($filters)
            ->limit(max(1, min(200, $limit)))
            ->get();
    }

    /**
     * @param array{
     *     search?: string|null,
     *     branch_id?: int|null,
     *     low_stock?: bool,
     * } $filters
     * @return LengthAwarePaginator<int, ProductStock>
     */
    public function paginate(array $filters = [], int $perPage = 20): LengthAwarePaginator
    {
        return $this->buildQuery($filters)
            ->paginate($perPage)
            ->withQueryString();
    }
}
