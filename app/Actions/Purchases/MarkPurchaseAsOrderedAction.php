<?php

namespace App\Actions\Purchases;

use App\Enums\PurchaseStatus;
use App\Models\Purchases\Purchase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class MarkPurchaseAsOrderedAction
{
    public function handle(Purchase $purchase): Purchase
    {
        return DB::transaction(function () use ($purchase): Purchase {
            /** @var Purchase $lockedPurchase */
            $lockedPurchase = Purchase::query()
                ->whereKey($purchase->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedPurchase->status !== PurchaseStatus::Draft) {
                throw ValidationException::withMessages([
                    'status' => 'Solo las compras en estado Borrador pueden marcarse como ordenadas.',
                ]);
            }

            $lockedPurchase->update([
                'status' => PurchaseStatus::Ordered,
            ]);

            return $lockedPurchase->refresh();
        });
    }

    public function __invoke(Purchase $purchase): Purchase
    {
        return $this->handle($purchase);
    }
}
