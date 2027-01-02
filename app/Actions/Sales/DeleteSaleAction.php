<?php

namespace App\Actions\Sales;

use App\Enums\SaleStatus;
use App\Models\Sales\Sale;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class DeleteSaleAction
{
    public function handle(Sale $sale, ?int $userId = null): bool
    {
        return DB::transaction(function () use ($sale): bool {
            $lockedSale = Sale::query()->lockForUpdate()->findOrFail($sale->id);

            if ($lockedSale->status !== SaleStatus::Pending) {
                throw ValidationException::withMessages([
                    'sale' => 'No se puede eliminar una venta completada o anulada. Utilizá la anulación.',
                ]);
            }

            return (bool) $lockedSale->delete();
        });
    }

    public function __invoke(Sale $sale, ?int $userId = null): bool
    {
        return $this->handle($sale, $userId);
    }
}
