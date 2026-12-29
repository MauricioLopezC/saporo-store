<?php

namespace App\Actions\Catalog;

use App\Models\Catalog\Product;

/**
 * @phpstan-type CreateProductInput array{
 *     name: string,
 *     category_id: int|numeric-string,
 *     price: float|int|numeric-string,
 *     unit: string,
 *     sku?: string|null,
 *     barcode?: string|null,
 *     description?: string|null,
 *     cost?: float|int|numeric-string|null,
 *     supplier_id?: int|numeric-string|null,
 *     is_active?: bool|int|string,
 * }
 */
class CreateProductAction
{
    public function __construct(
        private readonly GenerateProductSkuAction $generateSku,
    ) {}

    /**
     * @param  CreateProductInput  $data
     */
    public function handle(array $data): Product
    {
        if (empty($data['sku'])) {
            $data['sku'] = $this->generateSku->handle((int) $data['category_id']);
        }

        return Product::create($data);
    }

    /**
     * @param  CreateProductInput  $data
     */
    public function __invoke(array $data): Product
    {
        return $this->handle($data);
    }
}
