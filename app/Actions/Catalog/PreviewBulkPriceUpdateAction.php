<?php

namespace App\Actions\Catalog;

use App\Data\Catalog\BulkPricePreviewItemData;
use App\Models\Catalog\Product;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * @phpstan-type PreviewBulkPriceUpdateInput array{
 *     supplier_id?: int|numeric-string|null,
 *     category_id?: int|numeric-string|null,
 *     product_ids?: array<int, int|numeric-string>|null,
 *     percentage: float|int|numeric-string,
 *     apply_to: string,
 *     rounding: string,
 * }
 */
class PreviewBulkPriceUpdateAction
{
    /**
     * @param  PreviewBulkPriceUpdateInput  $data
     * @return Collection<int, BulkPricePreviewItemData>
     */
    public function handle(array $data): Collection
    {
        $percentage = (float) $data['percentage'];
        $applyTo = (string) $data['apply_to'];
        $rounding = (string) $data['rounding'];

        return $this->buildQuery($data)
            ->get(['id', 'sku', 'name', 'price', 'cost'])
            ->map(fn (Product $product): BulkPricePreviewItemData => $this->computeItem(
                product: $product,
                percentage: $percentage,
                applyTo: $applyTo,
                rounding: $rounding,
            ));
    }

    /**
     * @param array{
     *     supplier_id?: int|numeric-string|null,
     *     category_id?: int|numeric-string|null,
     *     product_ids?: array<int, int|numeric-string>|null,
     *     ...
     * } $filters
     * @return Builder<Product>
     */
    public function buildQuery(array $filters): Builder
    {
        $supplierId = (int) ($filters['supplier_id'] ?? 0);
        $categoryId = (int) ($filters['category_id'] ?? 0);
        $productIds = array_values(array_unique(array_map('intval', $filters['product_ids'] ?? [])));

        return Product::query()
            ->where('is_active', true)
            ->when(
                $supplierId !== 0,
                fn (Builder $query) => $query->where('supplier_id', $supplierId),
            )
            ->when(
                $categoryId !== 0,
                fn (Builder $query) => $query->where('category_id', $categoryId),
            )
            ->when(
                $productIds !== [],
                fn (Builder $query) => $query->whereIn('id', $productIds),
            )
            ->orderBy('name', 'asc')
            ->orderBy('id', 'asc');
    }

    public function computeItem(Product $product, float $percentage, string $applyTo, string $rounding): BulkPricePreviewItemData
    {
        $currentPrice = round((float) $product->price, 2);
        $currentCost = $product->cost !== null ? round((float) $product->cost, 2) : null;

        $newPrice = in_array($applyTo, ['price', 'both'], true)
            ? $this->calculateNewAmount($currentPrice, $percentage, $rounding)
            : $currentPrice;

        $newCost = null;

        if ($currentCost !== null) {
            $newCost = in_array($applyTo, ['cost', 'both'], true)
                ? $this->calculateNewAmount($currentCost, $percentage, $rounding)
                : $currentCost;
        }

        return new BulkPricePreviewItemData(
            product_id: $product->id,
            sku: $product->sku,
            name: $product->name,
            current_price: $this->formatDecimal($currentPrice),
            new_price: $this->formatDecimal($newPrice),
            price_diff: $this->formatDecimal($newPrice - $currentPrice),
            current_cost: $currentCost !== null ? $this->formatDecimal($currentCost) : null,
            new_cost: $newCost !== null ? $this->formatDecimal($newCost) : null,
            cost_diff: $currentCost !== null ? $this->formatDecimal($newCost - $currentCost) : null,
        );
    }

    public function calculateNewAmount(float $amount, float $percentage, string $rounding): float
    {
        $raw = round($amount * (1 + ($percentage / 100)), 6);

        $rounded = match ($rounding) {
            'nearest_10' => round($raw / 10) * 10,
            'nearest_100' => round($raw / 100) * 100,
            'ceil_10' => ceil($raw / 10) * 10,
            'ceil_100' => ceil($raw / 100) * 100,
            default => round($raw, 2),
        };

        return max(0.0, round($rounded, 2));
    }

    private function formatDecimal(float $value): string
    {
        if (abs($value) < 0.005) {
            return '0.00';
        }

        return number_format($value, 2, '.', '');
    }
}
