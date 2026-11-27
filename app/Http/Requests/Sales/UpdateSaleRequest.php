<?php

namespace App\Http\Requests\Sales;

use App\Models\Inventory\ProductStock;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class UpdateSaleRequest extends FormRequest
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
            'status' => [
                'required',
                'string',
                'in:PENDING,COMPLETED,CANCELLED',
                function ($attribute, $value, $fail) {
                    if ($value !== 'COMPLETED') {
                        return;
                    }
                    $sale = $this->route('sale');
                    if ($sale->status->value !== 'PENDING') {
                        return;
                    }
                    $sale->loadMissing('items.product');

                    $quantitiesByProduct = $sale->items
                        ->groupBy('product_id')
                        ->map(fn ($items) => (float) $items->sum('quantity'));

                    if ($quantitiesByProduct->isEmpty()) {
                        return;
                    }

                    $stocks = ProductStock::query()
                        ->where('branch_id', $sale->branch_id)
                        ->whereIn('product_id', $quantitiesByProduct->keys())
                        ->pluck('stock', 'product_id');

                    foreach ($quantitiesByProduct as $productId => $totalQuantity) {
                        $available = (float) ($stocks->get($productId) ?? 0);

                        if ($totalQuantity > $available) {
                            $item = $sale->items->firstWhere('product_id', $productId);
                            $productName = $item?->product?->name ?? "Producto #{$productId}";
                            $fail("Stock insuficiente para '{$productName}'. Disponible: {$available}");

                            return;
                        }
                    }
                },
            ],
            'discount' => ['nullable', 'numeric', 'min:0'],
            'tax' => ['nullable', 'numeric', 'min:0'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
