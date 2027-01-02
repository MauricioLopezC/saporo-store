<?php

namespace App\Actions\Inventory;

use App\Enums\StockMovementReason;
use App\Enums\StockMovementType;
use App\Models\Inventory\ProductStock;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * @phpstan-type UpsertProductStockInput array{
 *     product_id: int|numeric-string,
 *     branch_id: int|numeric-string,
 *     stock: float|int|numeric-string,
 *     min_stock: float|int|numeric-string,
 *     location?: string|null,
 * }
 */
class UpsertProductStockAction
{
    public function __construct(
        private readonly ApplyStockMovementAction $applyStockMovement,
    ) {}

    /**
     * @param  UpsertProductStockInput  $data
     */
    public function handle(array $data, ?int $userId = null): ProductStock
    {
        return DB::transaction(function () use ($data, $userId): ProductStock {
            $existing = ProductStock::query()
                ->where('product_id', $data['product_id'])
                ->where('branch_id', $data['branch_id'])
                ->lockForUpdate()
                ->first();

            if ($existing !== null) {
                throw ValidationException::withMessages([
                    'product_id' => 'Este producto ya tiene stock configurado en esta sucursal. Configurá su stock mínimo o registrá un movimiento de stock.',
                ]);
            }

            $location = isset($data['location']) && trim($data['location']) !== ''
                ? trim($data['location'])
                : null;

            $productStock = ProductStock::create([
                'product_id' => $data['product_id'],
                'branch_id' => $data['branch_id'],
                'stock' => 0,
                'min_stock' => $data['min_stock'],
                'location' => $location,
            ]);

            $initialStock = round((float) $data['stock'], 3);

            if ($initialStock > 0) {
                $this->applyStockMovement->handle([
                    'product_id' => $productStock->product_id,
                    'branch_id' => $productStock->branch_id,
                    'type' => StockMovementType::In,
                    'quantity' => $initialStock,
                    'reason' => 'Stock inicial',
                    'reason_code' => StockMovementReason::InitialStock,
                ], $userId);

                $productStock->refresh();
            }

            return $productStock;
        });
    }

    /**
     * @param  UpsertProductStockInput  $data
     */
    public function __invoke(array $data, ?int $userId = null): ProductStock
    {
        return $this->handle($data, $userId);
    }
}
