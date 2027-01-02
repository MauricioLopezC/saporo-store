<?php

namespace App\Data\Inventory;

use App\Data\Shared\ProductOptionData;
use App\Models\Inventory\StockTransferItem;
use Spatie\LaravelData\Data;

class StockTransferItemData extends Data
{
    public function __construct(
        public int $id,
        public float $quantity,
        public ProductOptionData $product,
    ) {}

    public static function fromModel(StockTransferItem $item): self
    {
        return new self(
            id: $item->id,
            quantity: (float) $item->quantity,
            product: ProductOptionData::from($item->product),
        );
    }
}
