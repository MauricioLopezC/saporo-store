<?php

namespace App\Actions\Purchases;

use App\Models\Purchases\Purchase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class DeletePurchaseAction
{
    public function handle(Purchase $purchase): void
    {
        DB::transaction(function () use ($purchase): void {
            /** @var Purchase $lockedPurchase */
            $lockedPurchase = Purchase::query()
                ->whereKey($purchase->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (! $lockedPurchase->status->isDeletable()) {
                throw ValidationException::withMessages([
                    'status' => 'Solo se pueden eliminar compras en estado Borrador o Cancelada.',
                ]);
            }

            $lockedPurchase->delete();
        });
    }

    public function __invoke(Purchase $purchase): void
    {
        $this->handle($purchase);
    }
}
