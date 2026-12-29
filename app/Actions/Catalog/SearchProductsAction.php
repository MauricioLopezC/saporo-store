<?php

namespace App\Actions\Catalog;

use App\Models\Catalog\Product;
use Illuminate\Database\Eloquent\Collection;

class SearchProductsAction
{
    /**
     * @param array{
     *     q?: string|null,
     *     branch_id?: int|null,
     *     supplier_id?: int|null,
     *     category_id?: int|null,
     *     ids?: array<int, int>|null,
     *     active_only?: bool,
     *     limit?: int,
     * } $filters
     * @return Collection<int, Product>
     */
    public function handle(array $filters = []): Collection
    {
        $q = trim((string) ($filters['q'] ?? ''));
        $branchId = isset($filters['branch_id']) ? (int) $filters['branch_id'] : null;
        $supplierId = isset($filters['supplier_id']) ? (int) $filters['supplier_id'] : null;
        $categoryId = isset($filters['category_id']) ? (int) $filters['category_id'] : null;
        $activeOnly = (bool) ($filters['active_only'] ?? true);
        $limit = max(1, min(100, (int) ($filters['limit'] ?? 20)));

        $ids = collect($filters['ids'] ?? [])
            ->filter(fn (mixed $id): bool => is_int($id) || (is_string($id) && ctype_digit(trim($id))))
            ->map(fn (mixed $id): int => (int) $id)
            ->unique()
            ->values();

        return Product::query()
            ->when($activeOnly, fn ($query) => $query->where('is_active', true))
            ->when($ids->isNotEmpty(), fn ($query) => $query->whereIn('id', $ids->all()))
            ->when($supplierId !== null && $ids->isEmpty(), fn ($query) => $query->where('supplier_id', $supplierId))
            ->when($categoryId !== null && $ids->isEmpty(), fn ($query) => $query->where('category_id', $categoryId))
            ->when($ids->isEmpty() && $q !== '', fn ($query) => $query->where(
                fn ($subQuery) => $subQuery->where('name', 'like', "%{$q}%")
                    ->orWhere('sku', 'like', "%{$q}%")
                    ->orWhere('barcode', 'like', "%{$q}%")
            ))
            ->when($branchId !== null, fn ($query) => $query->with([
                'productStock' => fn ($stockQuery) => $stockQuery
                    ->where('branch_id', $branchId)
                    ->select(['id', 'product_id', 'branch_id', 'stock', 'location']),
            ]))
            ->when($ids->isEmpty() && $q !== '', fn ($query) => $query->orderByRaw(
                'CASE WHEN LOWER(barcode) = LOWER(?) THEN 0 WHEN LOWER(sku) = LOWER(?) THEN 1 ELSE 2 END',
                [$q, $q],
            ))
            ->orderBy('name')
            ->limit($ids->isNotEmpty() ? $ids->count() : $limit)
            ->get(['id', 'name', 'sku', 'barcode', 'price', 'cost', 'unit', 'category_id', 'supplier_id', 'is_active']);
    }

    /**
     * @param array{
     *     q?: string|null,
     *     branch_id?: int|null,
     *     supplier_id?: int|null,
     *     category_id?: int|null,
     *     ids?: array<int, int>|null,
     *     active_only?: bool,
     *     limit?: int,
     * } $filters
     * @return Collection<int, Product>
     */
    public function __invoke(array $filters = []): Collection
    {
        return $this->handle($filters);
    }
}
