<?php

namespace App\Actions\Inventory;

use App\Enums\StockMovementReason;
use App\Enums\StockMovementType;
use App\Models\Inventory\ProductStock;
use App\Models\Inventory\StockMovement;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * @phpstan-type ApplyStockMovementInput array{
 *     product_id: int|numeric-string,
 *     branch_id: int|numeric-string,
 *     type: string|StockMovementType,
 *     quantity: float|int|numeric-string,
 *     reason?: string|null,
 *     reason_code?: string|StockMovementReason|null,
 *     reference_type?: string|null,
 *     reference_id?: int|null,
 * }
 */
class ApplyStockMovementAction
{
    /**
     * @param  ApplyStockMovementInput  $data
     */
    public function handle(array $data, ?int $userId = null): StockMovement
    {
        return DB::transaction(function () use ($data, $userId): StockMovement {
            $type = $data['type'] instanceof StockMovementType
                ? $data['type']
                : StockMovementType::from((string) $data['type']);

            $quantity = (float) $data['quantity'];

            if ($type->isPositive()) {
                if ($quantity <= 0) {
                    throw ValidationException::withMessages([
                        'quantity' => 'La cantidad para una entrada debe ser mayor a cero.',
                    ]);
                }

                $delta = abs($quantity);
            } elseif ($type->isNegative()) {
                if ($quantity <= 0) {
                    throw ValidationException::withMessages([
                        'quantity' => 'La cantidad para una salida debe ser mayor a cero.',
                    ]);
                }

                $delta = -abs($quantity);
            } else {
                if ($quantity == 0.0) {
                    throw ValidationException::withMessages([
                        'quantity' => 'La cantidad de ajuste debe ser distinta de cero.',
                    ]);
                }

                $delta = $quantity;
            }

            $stock = ProductStock::query()
                ->where('product_id', $data['product_id'])
                ->where('branch_id', $data['branch_id'])
                ->lockForUpdate()
                ->first();

            if ($stock === null) {
                if (! $type->isPositive()) {
                    throw ValidationException::withMessages([
                        'quantity' => 'No existe stock registrado para este producto en la sucursal seleccionada.',
                    ]);
                }

                $stock = ProductStock::create([
                    'product_id' => $data['product_id'],
                    'branch_id' => $data['branch_id'],
                    'stock' => 0,
                    'min_stock' => 0,
                ]);
            }

            $previous = (float) $stock->stock;
            $delta = round($delta, 3);
            $current = round($previous + $delta, 3);

            if ($current < 0) {
                throw ValidationException::withMessages([
                    'quantity' => "Stock insuficiente. Disponible: {$previous}",
                ]);
            }

            $stock->update(['stock' => $current]);

            $reasonCode = $data['reason_code'] ?? null;
            if (is_string($reasonCode) && $reasonCode !== '') {
                $reasonCode = StockMovementReason::tryFrom($reasonCode);
            }

            return StockMovement::create([
                'product_id' => $data['product_id'],
                'branch_id' => $data['branch_id'],
                'user_id' => $userId ?? Auth::id(),
                'type' => $type,
                'quantity' => round(abs($delta), 3),
                'delta' => $delta,
                'previous_stock' => $previous,
                'current_stock' => $current,
                'reason' => $data['reason'] ?? null,
                'reason_code' => $reasonCode,
                'reference_type' => $data['reference_type'] ?? null,
                'reference_id' => $data['reference_id'] ?? null,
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
