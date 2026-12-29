<?php

namespace App\Actions\Inventory;

use App\Enums\StockMovementType;
use App\Models\Inventory\ProductStock;
use App\Models\Inventory\StockMovement;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * @phpstan-type ApplyStockMovementInput array{
 *     product_id: int|numeric-string,
 *     branch_id: int|numeric-string,
 *     type: string,
 *     quantity: float|int|numeric-string,
 *     reason: string,
 * }
 */
class ApplyStockMovementAction
{
    /**
     * @param  ApplyStockMovementInput  $data
     */
    public function handle(array $data, ?int $userId = null): StockMovement
    {
        return DB::transaction(function () use ($data, $userId) {
            $stock = ProductStock::where('product_id', $data['product_id'])
                ->where('branch_id', $data['branch_id'])
                ->lockForUpdate()
                ->firstOrFail();

            $previous = (float) $stock->stock;
            $quantity = (float) $data['quantity'];

            if ($data['type'] === StockMovementType::In->value) {
                $stock->increment('stock', $quantity);
                $current = $previous + $quantity;
            } else {
                $newStock = max(0, $previous + $quantity);
                $stock->update(['stock' => $newStock]);
                $current = $newStock;
            }

            return StockMovement::create([
                'product_id' => $data['product_id'],
                'branch_id' => $data['branch_id'],
                'user_id' => $userId ?? Auth::id(),
                'type' => $data['type'],
                'quantity' => abs($quantity),
                'previous_stock' => $previous,
                'current_stock' => $current,
                'reason' => $data['reason'],
            ]);
        });
    }

    /**
     * @param  ApplyStockMovementInput  $data
     */
    public function __invoke(array $data, ?int $userId = null): StockMovement
    {
        return $this->handle($data, $userId);
    }
}
