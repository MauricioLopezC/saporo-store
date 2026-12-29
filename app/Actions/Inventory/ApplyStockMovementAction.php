<?php

namespace App\Actions\Inventory;

use App\Enums\StockMovementType;
use App\Models\Inventory\ProductStock;
use App\Models\Inventory\StockMovement;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class ApplyStockMovementAction
{
    /**
     * @param array{
     *     product_id: int,
     *     branch_id: int,
     *     type: string,
     *     quantity: int|float,
     *     reason: string,
     * } $data
     */
    public function handle(array $data, ?int $userId = null): StockMovement
    {
        return DB::transaction(function () use ($data, $userId) {
            $stock = ProductStock::where('product_id', $data['product_id'])
                ->where('branch_id', $data['branch_id'])
                ->lockForUpdate()
                ->firstOrFail();

            $previous = $stock->stock;

            if ($data['type'] === StockMovementType::In->value) {
                $stock->increment('stock', $data['quantity']);
                $current = $previous + $data['quantity'];
            } else {
                $newStock = max(0, $previous + $data['quantity']);
                $stock->update(['stock' => $newStock]);
                $current = $newStock;
            }

            return StockMovement::create([
                'product_id' => $data['product_id'],
                'branch_id' => $data['branch_id'],
                'user_id' => $userId ?? Auth::id(),
                'type' => $data['type'],
                'quantity' => abs($data['quantity']),
                'previous_stock' => $previous,
                'current_stock' => $current,
                'reason' => $data['reason'],
            ]);
        });
    }

    /**
     * @param array{
     *     product_id: int,
     *     branch_id: int,
     *     type: string,
     *     quantity: int|float,
     *     reason: string,
     * } $data
     */
    public function __invoke(array $data, ?int $userId = null): StockMovement
    {
        return $this->handle($data, $userId);
    }
}
