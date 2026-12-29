<?php

namespace App\Data\Purchases;

use Spatie\LaravelData\Data;

class PurchaseDraftItemData extends Data
{
    public function __construct(
        public int $product_id,
        public string $sku,
        public string $name,
        public float $quantity,
        public string $unit_cost,
        public ?float $current_stock = null,
        public ?float $min_stock = null,
    ) {}
}
