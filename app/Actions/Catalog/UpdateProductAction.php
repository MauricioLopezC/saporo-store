<?php

namespace App\Actions\Catalog;

use App\Models\Catalog\PriceChange;
use App\Models\Catalog\Product;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * @phpstan-type UpdateProductInput array{
 *     name: string,
 *     category_id: int|numeric-string,
 *     price: float|int|numeric-string,
 *     unit: string,
 *     sku?: string,
 *     barcode?: string|null,
 *     description?: string|null,
 *     cost?: float|int|numeric-string|null,
 *     supplier_id?: int|numeric-string|null,
 *     is_active?: bool|int|string,
 * }
 */
class UpdateProductAction
{
    /**
     * @param  UpdateProductInput  $data
     */
    public function handle(Product $product, array $data, ?int $userId = null, string $reason = 'Edición manual'): Product
    {
        return DB::transaction(function () use ($product, $data, $userId, $reason): Product {
            $previousPrice = number_format((float) $product->price, 2, '.', '');
            $previousCost = $product->cost !== null ? number_format((float) $product->cost, 2, '.', '') : null;

            $product->update($data);

            $newPrice = number_format((float) $product->price, 2, '.', '');
            $newCost = $product->cost !== null ? number_format((float) $product->cost, 2, '.', '') : null;

            if ($previousPrice !== $newPrice || $previousCost !== $newCost) {
                PriceChange::create([
                    'product_id' => $product->id,
                    'user_id' => $userId ?? Auth::id(),
                    'previous_price' => $previousPrice,
                    'new_price' => $newPrice,
                    'previous_cost' => $previousCost,
                    'new_cost' => $newCost,
                    'percentage' => null,
                    'reason' => $reason,
                    'batch_id' => null,
                ]);
            }

            return $product;
        });
    }

    /**
     * @param  UpdateProductInput  $data
     */
    public function __invoke(Product $product, array $data, ?int $userId = null, string $reason = 'Edición manual'): Product
    {
        return $this->handle($product, $data, $userId, $reason);
    }
}
