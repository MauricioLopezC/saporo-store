<?php

namespace App\Data\Catalog;

use Spatie\LaravelData\Data;

class BulkPricePreviewItemData extends Data
{
    public function __construct(
        public int $product_id,
        public string $sku,
        public string $name,
        public string $current_price,
        public string $new_price,
        public string $price_diff,
        public ?string $current_cost,
        public ?string $new_cost,
        public ?string $cost_diff,
    ) {}
}
