<?php

namespace App\Actions\Catalog;

use App\Models\Catalog\Product;

class CreateProductAction
{
    public function __construct(
        private readonly GenerateProductSkuAction $generateSku,
    ) {}

    /**
     * @param array{
     *     name: string,
     *     category_id: int,
     *     price: float|string,
     *     unit: string,
     *     sku?: string|null,
     *     barcode?: string|null,
     *     description?: string|null,
     *     cost?: float|string|null,
     *     supplier_id?: int|null,
     *     is_active?: bool,
     * } $data
     */
    public function handle(array $data): Product
    {
        if (empty($data['sku'])) {
            $data['sku'] = $this->generateSku->handle((int) $data['category_id']);
        }

        return Product::create($data);
    }

    /**
     * @param array{
     *     name: string,
     *     category_id: int,
     *     price: float|string,
     *     unit: string,
     *     sku?: string|null,
     *     barcode?: string|null,
     *     description?: string|null,
     *     cost?: float|string|null,
     *     supplier_id?: int|null,
     *     is_active?: bool,
     * } $data
     */
    public function __invoke(array $data): Product
    {
        return $this->handle($data);
    }
}
