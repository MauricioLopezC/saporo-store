<?php

namespace App\Actions\Inventory;

use App\Enums\StockMovementReason;
use App\Enums\StockMovementType;
use App\Models\Inventory\ProductStock;
use App\Models\Inventory\StockMovement;
use App\Models\Sales\Sale;
use Illuminate\Support\Facades\Auth;

class ReverseSaleStockOutAction
{
    public function handle(Sale $sale, ?int $userId = null): void
    {
        $sale->loadMissing('items');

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

        foreach ($sale->items as $item) {
            $stock = $stocks->get($item->product_id);

            if (! $stock) {
                continue;
            }

            $previous = $stock->stock;
            $stock->increment('stock', (float) $item->quantity);
            $stock->refresh();

            StockMovement::create([
                'product_id' => $item->product_id,
                'branch_id' => $sale->branch_id,
                'user_id' => $userId ?? Auth::id(),
                'type' => StockMovementType::In,
                'quantity' => abs((float) $item->quantity),
                'delta' => abs((float) $item->quantity),
                'previous_stock' => $previous,
                'current_stock' => $stock->stock,
                'reason' => "Reversión venta {$sale->sale_number}",
                'reason_code' => StockMovementReason::SaleReversal,
                'reference_type' => Sale::class,
                'reference_id' => $sale->id,
            ]);
        }
    }

    public function __invoke(Sale $sale, ?int $userId = null): void
    {
        $this->handle($sale, $userId);
    }
}
