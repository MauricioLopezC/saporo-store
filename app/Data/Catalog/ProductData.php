<?php

namespace App\Data\Catalog;

use App\Data\Shared\OptionData;
use App\Enums\ProductUnit;
use App\Models\Catalog\Product;
use Carbon\CarbonInterface;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Lazy;

class ProductData extends Data
{
    public function __construct(
        public int $id,
        public string $sku,
        public ?string $barcode,
        public string $name,
        public ?string $description,
        public string $price,
        public ?string $cost,
        public ProductUnit $unit,
        public int $category_id,
        public ?int $supplier_id,
        public bool $is_active,
        public ?CarbonInterface $created_at,
        public Lazy|OptionData|null $category,
        public Lazy|OptionData|null $supplier,
    ) {}

    public static function fromModel(Product $product): self
    {
        $canViewCost = ! (auth()->check() && ! auth()->user()->isAdmin());

        return new self(
            id: $product->id,
            sku: $product->sku,
            barcode: $product->barcode,
            name: $product->name,
            description: $product->description,
            price: (string) $product->price,
            cost: $canViewCost && $product->cost !== null ? (string) $product->cost : null,
            unit: $product->unit,
            category_id: $product->category_id,
            supplier_id: $product->supplier_id,
            is_active: (bool) $product->is_active,
            created_at: $product->created_at,
            category: Lazy::whenLoaded(
                'category',
                $product,
                fn (): ?OptionData => $product->category ? OptionData::from($product->category) : null,
            ),
            supplier: Lazy::whenLoaded(
                'supplier',
                $product,
                fn (): ?OptionData => $product->supplier ? OptionData::from($product->supplier) : null,
            ),
        );
    }
}
