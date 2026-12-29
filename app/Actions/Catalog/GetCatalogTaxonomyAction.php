<?php

namespace App\Actions\Catalog;

use App\Enums\ProductUnit;
use App\Models\Branches\Branch;
use App\Models\Catalog\Category;
use App\Models\Suppliers\Supplier;
use Illuminate\Database\Eloquent\Collection;

class GetCatalogTaxonomyAction
{
    /**
     * @return array{
     *     categories: Collection<int, Category>,
     *     suppliers: Collection<int, Supplier>,
     *     branches: Collection<int, Branch>,
     *     units: array<int, array{value: string, label: string}>,
     * }
     */
    public function handle(bool $activeOnly = true): array
    {
        $categories = Category::query()
            ->when($activeOnly, fn ($q) => $q->where('is_active', true))
            ->orderBy('name')
            ->get(['id', 'name', 'is_active']);

        $suppliers = Supplier::query()
            ->when($activeOnly, fn ($q) => $q->where('is_active', true))
            ->orderBy('name')
            ->get(['id', 'name', 'is_active']);

        $branches = Branch::query()
            ->when($activeOnly, fn ($q) => $q->where('is_active', true))
            ->orderBy('name')
            ->get(['id', 'name', 'is_active']);

        $units = array_map(
            fn (ProductUnit $unit): array => [
                'value' => $unit->value,
                'label' => $unit->label(),
            ],
            ProductUnit::cases(),
        );

        return [
            'categories' => $categories,
            'suppliers' => $suppliers,
            'branches' => $branches,
            'units' => $units,
        ];
    }

    /**
     * @return array{
     *     categories: Collection<int, Category>,
     *     suppliers: Collection<int, Supplier>,
     *     branches: Collection<int, Branch>,
     *     units: array<int, array{value: string, label: string}>,
     * }
     */
    public function __invoke(bool $activeOnly = true): array
    {
        return $this->handle($activeOnly);
    }
}
