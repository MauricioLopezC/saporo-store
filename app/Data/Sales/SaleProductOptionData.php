<?php

namespace App\Data\Sales;

use App\Enums\ProductUnit;
use App\Models\Catalog\Product;
use Spatie\LaravelData\Data;

class SaleProductOptionData extends Data
{
    public function __construct(
        public int $id,
        public string $name,
        public string $sku,
        public ?string $barcode,
        public string $price,
        public ProductUnit $unit,
    ) {}

    public static function fromModel(Product $product): self
    {
        return new self(
            id: $product->id,
            name: $product->name,
            sku: $product->sku,
            barcode: $product->barcode,
            price: (string) $product->price,
            unit: $product->unit,
        );
    }
}
