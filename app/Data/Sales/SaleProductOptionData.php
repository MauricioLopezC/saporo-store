<?php

namespace App\Data\Sales;

use App\Enums\ProductUnit;
use App\Models\Catalog\Product;
use App\Models\Inventory\ProductStock;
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
        public ?float $available_stock = null,
        public ?string $location = null,
        public ?string $cost = null,
    ) {}

    public static function fromModel(Product $product): self
    {
        $availableStock = null;
        $location = null;

        if ($product->relationLoaded('productStock')) {
            /** @var ProductStock|null $stockRecord */
            $stockRecord = $product->productStock->first();
            $availableStock = $stockRecord !== null ? (float) $stockRecord->stock : 0.0;
            $location = $stockRecord?->location;
        }

        $canViewCost = ! (auth()->check() && ! auth()->user()->isAdmin());

        return new self(
            id: $product->id,
            name: $product->name,
            sku: $product->sku,
            barcode: $product->barcode,
            price: (string) $product->price,
            unit: $product->unit,
            available_stock: $availableStock,
            location: $location,
            cost: $canViewCost && $product->cost !== null ? (string) $product->cost : null,
        );
    }
}
