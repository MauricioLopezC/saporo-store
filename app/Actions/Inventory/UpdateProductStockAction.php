<?php

namespace App\Actions\Inventory;

use App\Models\Inventory\ProductStock;

class UpdateProductStockAction
{
    /**
     * @param array{
     *     stock: int,
     *     min_stock: int,
     * } $data
     */
    public function handle(ProductStock $productStock, array $data): ProductStock
    {
        $productStock->update($data);

        return $productStock;
    }

    /**
     * @param array{
     *     stock: int,
     *     min_stock: int,
     * } $data
     */
    public function __invoke(ProductStock $productStock, array $data): ProductStock
    {
        return $this->handle($productStock, $data);
    }
}
