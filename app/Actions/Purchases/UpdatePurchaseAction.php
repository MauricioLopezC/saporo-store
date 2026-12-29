<?php

namespace App\Actions\Purchases;

use App\Enums\PurchaseStatus;
use App\Models\Purchases\Purchase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * @phpstan-type UpdatePurchaseInput array{
 *     branch_id: int|numeric-string,
 *     supplier_id: int|numeric-string,
 *     status: string,
 *     invoice_number?: string|null,
 *     notes?: string|null,
 *     items: array<array{product_id: int|numeric-string, quantity: float|int|numeric-string, unit_cost: float|int|numeric-string}>,
 * }
 */
class UpdatePurchaseAction
{
    /**
     * @param  UpdatePurchaseInput  $data
     */
    public function handle(Purchase $purchase, array $data): Purchase
    {
        return DB::transaction(function () use ($purchase, $data): Purchase {
            /** @var Purchase $lockedPurchase */
            $lockedPurchase = Purchase::query()
                ->whereKey($purchase->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (! $lockedPurchase->status->isEditable()) {
                throw ValidationException::withMessages([
                    'status' => 'No se puede modificar una compra que ya fue recibida o cancelada.',
                ]);
            }

            $newStatus = PurchaseStatus::from($data['status']);

            if ($newStatus === PurchaseStatus::Received) {
                throw ValidationException::withMessages([
                    'status' => 'Para marcar una compra como recibida, utilizá la acción de recepción de mercadería.',
                ]);
            }

            $preparedItems = collect($data['items'])->map(function (array $item): array {
                $quantity = (float) $item['quantity'];
                $unitCost = (float) $item['unit_cost'];

                return [
                    'product_id' => (int) $item['product_id'],
                    'quantity' => $quantity,
                    'unit_cost' => $unitCost,
                    'subtotal' => round($quantity * $unitCost, 2),
                ];
            });

            $total = round($preparedItems->sum(fn (array $item): float => $item['subtotal']), 2);
            $invoiceNumber = isset($data['invoice_number']) && trim((string) $data['invoice_number']) !== ''
                ? trim((string) $data['invoice_number'])
                : null;
            $notes = isset($data['notes']) && trim((string) $data['notes']) !== ''
                ? trim((string) $data['notes'])
                : null;

            $lockedPurchase->update([
                'branch_id' => $data['branch_id'],
                'supplier_id' => $data['supplier_id'],
                'status' => $newStatus,
                'invoice_number' => $invoiceNumber,
                'total' => $total,
                'notes' => $notes,
            ]);

            $lockedPurchase->items()->delete();

            foreach ($preparedItems as $item) {
                $lockedPurchase->items()->create($item);
            }

            return $lockedPurchase->refresh();
        });
    }

    /**
     * @param  UpdatePurchaseInput  $data
     */
    public function __invoke(Purchase $purchase, array $data): Purchase
    {
        return $this->handle($purchase, $data);
    }
}
