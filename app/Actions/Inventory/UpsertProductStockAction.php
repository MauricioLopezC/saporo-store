<?php

namespace App\Actions\Inventory;

use App\Models\Inventory\ProductStock;

class UpsertProductStockAction
{
    /**
     * @param array{
     *     product_id: int,
     *     branch_id: int,
     *     stock: int,
     *     min_stock: int,
     * } $data
     */
    public function handle(array $data): ProductStock
    {
        return ProductStock::updateOrCreate(
            ['product_id' => $data['product_id'], 'branch_id' => $data['branch_id']],
            ['stock' => $data['stock'], 'min_stock' => $data['min_stock']],
        );
    }

    /**
     * @param array{
     *     product_id: int,
     *     branch_id: int,
     *     stock: int,
     *     min_stock: int,
     * } $data
     */
    public function __invoke(array $data): ProductStock
    {
        return $this->handle($data);
    }
}
