<?php

namespace App\Data\Shared;

use Spatie\LaravelData\Data;

class ProductOptionData extends Data
{
    public function __construct(
        public int $id,
        public string $name,
        public string $sku,
    ) {}
}
