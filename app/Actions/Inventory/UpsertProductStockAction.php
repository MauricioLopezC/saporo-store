<?php

namespace App\Actions\Inventory;

use App\Models\Inventory\ProductStock;

/**
 * @phpstan-type UpsertProductStockInput array{
 *     product_id: int|numeric-string,
 *     branch_id: int|numeric-string,
 *     stock: float|int|numeric-string,
 *     min_stock: float|int|numeric-string,
 *     location?: string|null,
 * }
 */
class UpsertProductStockAction
{
    /**
     * @param  UpsertProductStockInput  $data
     */
    public function handle(array $data): ProductStock
    {
        $location = isset($data['location']) && trim($data['location']) !== ''
            ? trim($data['location'])
            : null;

        return ProductStock::updateOrCreate(
            ['product_id' => $data['product_id'], 'branch_id' => $data['branch_id']],
            [
                'stock' => $data['stock'],
                'min_stock' => $data['min_stock'],
                'location' => $location,
            ],
        );
    }

    /**
     * @param  UpsertProductStockInput  $data
     */
    public function __invoke(array $data): ProductStock
    {
        return $this->handle($data);
    }
}
