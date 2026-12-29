<?php

namespace App\Actions\Inventory;

use App\Models\Inventory\ProductStock;

class UpdateProductStockAction
{
    /**
     * @param array{
     *     stock: int,
     *     min_stock: int,
     *     location?: string|null,
     * } $data
     */
    public function handle(ProductStock $productStock, array $data): ProductStock
    {
        if (array_key_exists('location', $data)) {
            $data['location'] = $data['location'] !== null && trim($data['location']) !== ''
                ? trim($data['location'])
                : null;
        }

        $productStock->update($data);

        return $productStock;
    }

    /**
     * @param array{
     *     stock: int,
     *     min_stock: int,
     *     location?: string|null,
     * } $data
     */
    public function __invoke(ProductStock $productStock, array $data): ProductStock
    {
        return $this->handle($productStock, $data);
    }
}
