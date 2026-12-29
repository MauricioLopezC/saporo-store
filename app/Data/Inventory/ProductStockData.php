<?php

namespace App\Data\Inventory;

use App\Data\Shared\OptionData;
use App\Data\Shared\ProductOptionData;
use App\Models\Inventory\ProductStock;
use Spatie\LaravelData\Data;

class ProductStockData extends Data
{
    public function __construct(
        public int $id,
        public float $stock,
        public float $min_stock,
        public ?string $location,
        public ProductOptionData $product,
        public OptionData $branch,
    ) {}

    public static function fromModel(ProductStock $productStock): self
    {
        return new self(
            id: $productStock->id,
            stock: (float) $productStock->stock,
            min_stock: (float) $productStock->min_stock,
            location: $productStock->location,
            product: ProductOptionData::from($productStock->product),
            branch: OptionData::from($productStock->branch),
        );
    }
}
