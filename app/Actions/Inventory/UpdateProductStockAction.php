<?php

namespace App\Actions\Inventory;

use App\Models\Inventory\ProductStock;

/**
 * @phpstan-type UpdateProductStockInput array{
 *     min_stock: float|int|numeric-string,
 *     location?: string|null,
 * }
 */
class UpdateProductStockAction
{
    /**
     * @param  UpdateProductStockInput  $data
     */
    public function handle(ProductStock $productStock, array $data): ProductStock
    {
        $payload = [
            'min_stock' => $data['min_stock'],
        ];

        if (array_key_exists('location', $data)) {
            $payload['location'] = $data['location'] !== null && trim($data['location']) !== ''
                ? trim($data['location'])
                : null;
        }

        $productStock->update($payload);

        return $productStock;
    }

    /**
     * @param  UpdateProductStockInput  $data
     */
    public function __invoke(ProductStock $productStock, array $data): ProductStock
    {
        return $this->handle($productStock, $data);
    }
}
