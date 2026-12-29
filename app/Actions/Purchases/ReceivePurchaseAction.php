<?php

namespace App\Actions\Purchases;

use App\Enums\PurchaseStatus;
use App\Enums\StockMovementType;
use App\Models\Inventory\ProductStock;
use App\Models\Inventory\StockMovement;
use App\Models\Purchases\Purchase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ReceivePurchaseAction
{
    /**
     * @param array{
     *     invoice_number?: string|null,
     *     notes?: string|null,
     *     update_product_cost?: bool,
     * } $data
     */
    public function handle(Purchase $purchase, array $data = [], ?int $userId = null): Purchase
    {
        return DB::transaction(function () use ($purchase, $data, $userId): Purchase {
            /** @var Purchase $lockedPurchase */
            $lockedPurchase = Purchase::query()
                ->whereKey($purchase->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (! $lockedPurchase->status->isReceivable()) {
                throw ValidationException::withMessages([
                    'status' => 'Solo se pueden recibir compras en estado Borrador u Ordenada.',
                ]);
            }

            $lockedPurchase->load('items.product');

            if ($lockedPurchase->items->isEmpty()) {
                throw ValidationException::withMessages([
                    'items' => 'La compra no tiene ítems para recibir.',
                ]);
            }

            $productIds = $lockedPurchase->items
                ->pluck('product_id')
                ->unique()
                ->sort()
                ->values();

            $stocks = ProductStock::query()
                ->where('branch_id', $lockedPurchase->branch_id)
                ->whereIn('product_id', $productIds)
                ->orderBy('product_id')
                ->lockForUpdate()
                ->get()
                ->keyBy('product_id');

            $updateProductCost = (bool) ($data['update_product_cost'] ?? false);

            foreach ($lockedPurchase->items as $item) {
                /** @var ProductStock|null $stock */
                $stock = $stocks->get($item->product_id);
                $quantity = (float) $item->quantity;

                if ($stock === null) {
                    $previousStock = 0.0;
                    $stock = ProductStock::create([
                        'product_id' => $item->product_id,
                        'branch_id' => $lockedPurchase->branch_id,
                        'stock' => $quantity,
                        'min_stock' => 0,
                    ]);
                    $stocks->put($item->product_id, $stock);
                    $currentStock = (float) $stock->stock;
                } else {
                    $previousStock = (float) $stock->stock;
                    $stock->increment('stock', $quantity);
                    $stock->refresh();
                    $currentStock = (float) $stock->stock;
                }

                StockMovement::create([
                    'product_id' => $item->product_id,
                    'branch_id' => $lockedPurchase->branch_id,
                    'user_id' => $userId ?? Auth::id(),
                    'type' => StockMovementType::In,
                    'quantity' => $quantity,
                    'previous_stock' => $previousStock,
                    'current_stock' => $currentStock,
                    'reason' => "Compra {$lockedPurchase->purchase_number}",
                    'reference_id' => $lockedPurchase->id,
                ]);

                if ($updateProductCost && $item->product !== null) {
                    $item->product->update([
                        'cost' => $item->unit_cost,
                    ]);
                }
            }

            $invoiceNumber = array_key_exists('invoice_number', $data)
                ? (trim((string) $data['invoice_number']) !== '' ? trim((string) $data['invoice_number']) : null)
                : $lockedPurchase->invoice_number;

            $notes = array_key_exists('notes', $data)
                ? (trim((string) $data['notes']) !== '' ? trim((string) $data['notes']) : null)
                : $lockedPurchase->notes;

            $lockedPurchase->update([
                'status' => PurchaseStatus::Received,
                'invoice_number' => $invoiceNumber,
                'notes' => $notes,
                'received_at' => now(),
            ]);

            return $lockedPurchase->fresh();
        });
    }

    /**
     * @param array{
     *     invoice_number?: string|null,
     *     notes?: string|null,
     *     update_product_cost?: bool,
     * } $data
     */
    public function __invoke(Purchase $purchase, array $data = [], ?int $userId = null): Purchase
    {
        return $this->handle($purchase, $data, $userId);
    }
}
