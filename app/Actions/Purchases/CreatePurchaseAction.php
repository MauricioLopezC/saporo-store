<?php

namespace App\Actions\Purchases;

use App\Enums\PurchaseStatus;
use App\Models\Purchases\Purchase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class CreatePurchaseAction
{
    public function __construct(
        private readonly GeneratePurchaseNumberAction $generatePurchaseNumber,
    ) {}

    /**
     * @param array{
     *     branch_id: int,
     *     supplier_id: int,
     *     status?: string,
     *     invoice_number?: string|null,
     *     notes?: string|null,
     *     items: array<array{product_id: int, quantity: float|int|string, unit_cost: float|int|string}>,
     * } $data
     */
    public function handle(array $data, ?int $userId = null): Purchase
    {
        return DB::transaction(function () use ($data, $userId): Purchase {
            $purchaseNumber = $this->generatePurchaseNumber->handle();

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

            $total = round((float) $preparedItems->sum('subtotal'), 2);
            $invoiceNumber = isset($data['invoice_number']) && trim((string) $data['invoice_number']) !== ''
                ? trim((string) $data['invoice_number'])
                : null;
            $notes = isset($data['notes']) && trim((string) $data['notes']) !== ''
                ? trim((string) $data['notes'])
                : null;

            $purchase = Purchase::create([
                'purchase_number' => $purchaseNumber,
                'branch_id' => $data['branch_id'],
                'supplier_id' => $data['supplier_id'],
                'user_id' => $userId ?? Auth::id(),
                'status' => isset($data['status']) ? PurchaseStatus::from($data['status']) : PurchaseStatus::Draft,
                'invoice_number' => $invoiceNumber,
                'total' => $total,
                'notes' => $notes,
            ]);

            foreach ($preparedItems as $item) {
                $purchase->items()->create($item);
            }

            return $purchase;
        });
    }

    /**
     * @param array{
     *     branch_id: int,
     *     supplier_id: int,
     *     status?: string,
     *     invoice_number?: string|null,
     *     notes?: string|null,
     *     items: array<array{product_id: int, quantity: float|int|string, unit_cost: float|int|string}>,
     * } $data
     */
    public function __invoke(array $data, ?int $userId = null): Purchase
    {
        return $this->handle($data, $userId);
    }
}
