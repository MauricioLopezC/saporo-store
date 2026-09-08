<?php

namespace App\Actions\Inventory;

use App\Enums\StockMovementType;
use App\Models\Inventory\ProductStock;
use App\Models\Inventory\StockMovement;
use App\Models\Sales\Sale;
use Illuminate\Support\Facades\Auth;

class ReverseSaleStockOutAction
{
    public function handle(Sale $sale): void
    {
        foreach ($sale->items as $item) {
            $stock = ProductStock::where('product_id', $item->product_id)
                ->where('branch_id', $sale->branch_id)
                ->lockForUpdate()
                ->first();

            if (! $stock) {
                continue;
            }

            $previous = $stock->stock;
            $stock->increment('stock', $item->quantity);

            StockMovement::create([
                'product_id' => $item->product_id,
                'branch_id' => $sale->branch_id,
                'user_id' => Auth::id(),
                'type' => StockMovementType::In,
                'quantity' => $item->quantity,
                'previous_stock' => $previous,
                'current_stock' => $previous + $item->quantity,
                'reason' => "Reversión venta {$sale->sale_number}",
                'reference_id' => $sale->id,
            ]);
        }
    }

    public function __invoke(Sale $sale): void
    {
        $this->handle($sale);
    }
}
