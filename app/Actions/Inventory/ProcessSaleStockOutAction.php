<?php

namespace App\Actions\Inventory;

use App\Enums\StockMovementType;
use App\Models\Inventory\ProductStock;
use App\Models\Inventory\StockMovement;
use App\Models\Sales\Sale;
use Illuminate\Support\Facades\Auth;

class ProcessSaleStockOutAction
{
    public function handle(Sale $sale): void
    {
        foreach ($sale->items as $item) {
            $stock = ProductStock::where('product_id', $item->product_id)
                ->where('branch_id', $sale->branch_id)
                ->first();

            $previousStock = $stock?->stock ?? 0;
            $currentStock = max(0, $previousStock - $item->quantity);

            if ($stock) {
                $stock->decrement('stock', $item->quantity);
            }

            StockMovement::create([
                'product_id' => $item->product_id,
                'branch_id' => $sale->branch_id,
                'user_id' => Auth::id(),
                'type' => StockMovementType::Out,
                'quantity' => $item->quantity,
                'previous_stock' => $previousStock,
                'current_stock' => $currentStock,
                'reason' => "Venta {$sale->sale_number}",
                'reference_id' => $sale->id,
            ]);
        }
    }

    public function __invoke(Sale $sale): void
    {
        $this->handle($sale);
    }
}
