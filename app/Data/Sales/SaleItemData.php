<?php

namespace App\Data\Sales;

use App\Data\Shared\ProductOptionData;
use App\Models\Sales\SaleItem;
use Spatie\LaravelData\Data;

class SaleItemData extends Data
{
    public function __construct(
        public int $id,
        public string $quantity,
        public string $unit_price,
        public string $discount,
        public string $subtotal,
        public ProductOptionData $product,
    ) {}

    public static function fromModel(SaleItem $item): self
    {
        return new self(
            id: $item->id,
            quantity: (string) $item->quantity,
            unit_price: (string) $item->unit_price,
            discount: (string) $item->discount,
            subtotal: (string) $item->subtotal,
            product: ProductOptionData::from($item->product),
        );
    }
}
