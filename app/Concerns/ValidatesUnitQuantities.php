<?php

namespace App\Concerns;

use App\Models\Catalog\Product;
use Illuminate\Validation\Validator;

trait ValidatesUnitQuantities
{
    /**
     * Rejects decimals for products whose unit is only counted whole, such as units or boxes.
     *
     * @param  array<string, array{product_id: mixed, quantity: mixed}>  $entries  Keyed by the field that receives the error.
     */
    protected function validateUnitQuantities(Validator $validator, array $entries): void
    {
        $entries = array_filter(
            $entries,
            fn (array $entry): bool => is_numeric($entry['product_id']) && is_numeric($entry['quantity']),
        );

        if ($entries === []) {
            return;
        }

        $products = Product::query()
            ->withTrashed()
            ->whereIn('id', array_unique(array_map(fn (array $entry): int => (int) $entry['product_id'], array_values($entries))))
            ->get(['id', 'unit'])
            ->keyBy('id');

        foreach ($entries as $field => $entry) {
            $unit = $products->get((int) $entry['product_id'])?->unit;

            if ($unit !== null && ! $unit->allowsQuantity((float) $entry['quantity'])) {
                $validator->errors()->add($field, $unit->wholeQuantityMessage());
            }
        }
    }

    /**
     * Same check for each row of the `items` input.
     */
    protected function validateItemUnitQuantities(Validator $validator): void
    {
        $items = $this->input('items');
        $entries = [];

        foreach (is_array($items) ? $items : [] as $index => $item) {
            if (is_array($item)) {
                $entries["items.{$index}.quantity"] = [
                    'product_id' => $item['product_id'] ?? null,
                    'quantity' => $item['quantity'] ?? null,
                ];
            }
        }

        $this->validateUnitQuantities($validator, $entries);
    }
}
