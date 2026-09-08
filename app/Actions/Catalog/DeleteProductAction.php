<?php

namespace App\Actions\Catalog;

use App\Models\Catalog\Product;

class DeleteProductAction
{
    public function handle(Product $product): bool
    {
        return (bool) $product->delete();
    }

    public function __invoke(Product $product): bool
    {
        return $this->handle($product);
    }
}
