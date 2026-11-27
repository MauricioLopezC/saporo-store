<?php

namespace App\Http\Requests\Sales;

use App\Models\Catalog\Product;
use App\Models\Inventory\ProductStock;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class StoreSaleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'branch_id' => ['required', 'integer', 'exists:branches,id'],
            'customer_id' => ['nullable', 'integer', 'exists:customers,id'],
            'status' => ['required', 'string', 'in:PENDING,COMPLETED'],
            'discount' => ['nullable', 'numeric', 'min:0'],
            'tax' => ['nullable', 'numeric', 'min:0'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['required', 'integer', 'exists:products,id'],
            'items.*.quantity' => ['required', 'numeric', 'min:0.001'],
            'items.*.unit_price' => ['required', 'numeric', 'min:0'],
            'items.*.discount' => ['nullable', 'numeric', 'min:0'],
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $items = $this->input('items', []);

                if (! is_array($items) || $items === []) {
                    return;
                }

                $productIds = collect($items)
                    ->pluck('product_id')
                    ->filter(fn ($id) => is_numeric($id))
                    ->map(fn ($id) => (int) $id)
                    ->unique()
                    ->values();

                if ($productIds->isEmpty()) {
                    return;
                }

                $products = Product::query()
                    ->whereIn('id', $productIds)
                    ->get(['id', 'name', 'unit'])
                    ->keyBy('id');

                foreach ($items as $index => $item) {
                    $productId = $item['product_id'] ?? null;
                    $quantity = $item['quantity'] ?? null;

                    if (! is_numeric($productId) || ! is_numeric($quantity)) {
                        continue;
                    }

                    $product = $products->get((int) $productId);

                    if ($product?->unit?->isInteger() && floor((float) $quantity) != (float) $quantity) {
                        $validator->errors()->add(
                            "items.{$index}.quantity",
                            "La cantidad para '{$product->unit->label()}' debe ser un número entero."
                        );
                    }
                }

                if ($this->input('status') !== 'COMPLETED' || ! is_numeric($this->input('branch_id'))) {
                    return;
                }

                $stocks = ProductStock::query()
                    ->where('branch_id', (int) $this->input('branch_id'))
                    ->whereIn('product_id', $productIds)
                    ->pluck('stock', 'product_id');

                $accumulated = [];

                foreach ($items as $index => $item) {
                    $productId = $item['product_id'] ?? null;
                    $quantity = $item['quantity'] ?? null;

                    if (! is_numeric($productId) || ! is_numeric($quantity)) {
                        continue;
                    }

                    $id = (int) $productId;
                    $available = (float) ($stocks->get($id) ?? 0);
                    $accumulated[$id] = ($accumulated[$id] ?? 0.0) + (float) $quantity;

                    if ($accumulated[$id] > $available) {
                        $validator->errors()->add(
                            "items.{$index}.quantity",
                            "Stock insuficiente. Disponible: {$available}"
                        );
                    }
                }
            },
        ];
    }
}
