<?php

namespace App\Actions\Inventory;

use App\Enums\StockMovementReason;
use App\Enums\StockMovementType;
use App\Models\Inventory\ProductStock;
use App\Models\Inventory\StockMovement;
use App\Models\Sales\Sale;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

class ProcessSaleStockOutAction
{
    public function handle(Sale $sale, ?string $errorKey = null, ?int $userId = null): void
    {
        $sale->loadMissing('items.product');

        $productIds = $sale->items
            ->pluck('product_id')
            ->unique()
            ->sort()
            ->values();

        if ($productIds->isEmpty()) {
            return;
        }

        $stocks = ProductStock::query()
            ->where('branch_id', $sale->branch_id)
            ->whereIn('product_id', $productIds)
            ->orderBy('product_id')
            ->lockForUpdate()
            ->get()
            ->keyBy('product_id');

        foreach ($sale->items as $index => $item) {
            $stock = $stocks->get($item->product_id);
            $previousStock = (float) ($stock->stock ?? 0);

            if (! $stock || $previousStock < (float) $item->quantity) {
                $key = $errorKey ?? "items.{$index}.quantity";
                $productName = $item->product->name ?? "Producto #{$item->product_id}";

                throw ValidationException::withMessages([
                    $key => "Stock insuficiente para '{$productName}'. Disponible: {$previousStock}",
                ]);
            }

            $stock->decrement('stock', (float) $item->quantity);
            $stock->refresh();
            $currentStock = $stock->stock;

            StockMovement::create([
                'product_id' => $item->product_id,
                'branch_id' => $sale->branch_id,
                'user_id' => $userId ?? Auth::id(),
                'type' => StockMovementType::Out,
                'quantity' => abs((float) $item->quantity),
                'delta' => -abs((float) $item->quantity),
                'previous_stock' => $previousStock,
                'current_stock' => $currentStock,
                'reason' => "Venta {$sale->sale_number}",
                'reason_code' => StockMovementReason::Sale,
                'reference_type' => Sale::class,
                'reference_id' => $sale->id,
            ]);
        }
    }

    public function __invoke(Sale $sale, ?string $errorKey = null, ?int $userId = null): void
    {
        $this->handle($sale, $errorKey, $userId);
    }
}
