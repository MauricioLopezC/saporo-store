<?php

namespace App\Data\Purchases;

use App\Data\Shared\ProductOptionData;
use App\Models\Purchases\PurchaseItem;
use Spatie\LaravelData\Data;

class PurchaseItemData extends Data
{
    public function __construct(
        public int $id,
        public int $product_id,
        public string $quantity,
        public string $unit_cost,
        public string $subtotal,
        public ProductOptionData $product,
    ) {}

    public static function fromModel(PurchaseItem $item): self
    {
        return new self(
            id: $item->id,
            product_id: $item->product_id,
            quantity: (string) $item->quantity,
            unit_cost: (string) $item->unit_cost,
            subtotal: (string) $item->subtotal,
            product: ProductOptionData::from($item->product),
        );
    }
}
