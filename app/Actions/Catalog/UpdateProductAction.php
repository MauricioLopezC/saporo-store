<?php

namespace App\Actions\Catalog;

use App\Models\Catalog\Product;

class UpdateProductAction
{
    /**
     * @param array{
     *     name: string,
     *     category_id: int,
     *     price: float|string,
     *     unit: string,
     *     sku?: string,
     *     barcode?: string|null,
     *     description?: string|null,
     *     cost?: float|string|null,
     *     supplier_id?: int|null,
     *     is_active?: bool,
     * } $data
     */
    public function handle(Product $product, array $data): Product
    {
        $product->update($data);

        return $product;
    }

    /**
     * @param array{
     *     name: string,
     *     category_id: int,
     *     price: float|string,
     *     unit: string,
     *     sku?: string,
     *     barcode?: string|null,
     *     description?: string|null,
     *     cost?: float|string|null,
     *     supplier_id?: int|null,
     *     is_active?: bool,
     * } $data
     */
    public function __invoke(Product $product, array $data): Product
    {
        return $this->handle($product, $data);
    }
}
