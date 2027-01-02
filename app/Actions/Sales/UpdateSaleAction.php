<?php

namespace App\Actions\Sales;

use App\Actions\CashRegister\RecordSaleCashMovementsAction;
use App\Actions\CashRegister\ReverseSaleCashMovementsAction;
use App\Actions\Inventory\ProcessSaleStockOutAction;
use App\Actions\Inventory\ReverseSaleStockOutAction;
use App\Enums\PaymentMethod;
use App\Enums\SaleStatus;
use App\Models\Sales\Sale;
use Illuminate\Support\Facades\DB;

/**
 * @phpstan-type UpdateSaleInput array{
 *     status: string,
 *     discount?: float|int|numeric-string|null,
 *     tax?: float|int|numeric-string|null,
 *     notes?: string|null,
 *     payments?: array<array{payment_method: string, amount: float|int|numeric-string, amount_tendered?: float|int|numeric-string|null, reference?: string|null}>|null,
 * }
 */
class UpdateSaleAction
{
    public function __construct(
        private readonly ProcessSaleStockOutAction $processStockOut,
        private readonly ReverseSaleStockOutAction $reverseStockOut,
        private readonly RecordSaleCashMovementsAction $recordSaleCashMovements,
        private readonly ReverseSaleCashMovementsAction $reverseSaleCashMovements,
    ) {}

    /**
     * @param  UpdateSaleInput  $data
     */
    public function handle(Sale $sale, array $data, ?int $userId = null): Sale
    {
        return DB::transaction(function () use ($sale, $data, $userId): Sale {
            $lockedSale = Sale::query()->lockForUpdate()->findOrFail($sale->id);
            $previousStatus = $lockedSale->status;

            $updateData = [
                'status' => $data['status'],
                'notes' => array_key_exists('notes', $data) ? $data['notes'] : $lockedSale->notes,
            ];

            if ($previousStatus === SaleStatus::Pending) {
                $discount = $data['discount'] ?? $lockedSale->discount;
                $tax = $data['tax'] ?? $lockedSale->tax;

                $updateData['discount'] = $discount;
                $updateData['tax'] = $tax;
                $updateData['total'] = $lockedSale->subtotal - $discount + $tax;
            }

            $lockedSale->update($updateData);

            $newStatus = $lockedSale->status;

            if ($previousStatus === SaleStatus::Pending && $newStatus === SaleStatus::Completed) {
                if (! empty($data['payments'])) {
                    $lockedSale->payments()->delete();

                    foreach ($data['payments'] as $payment) {
                        $isCash = $payment['payment_method'] === PaymentMethod::Cash->value;
                        $amountTendered = $isCash ? ($payment['amount_tendered'] ?? null) : null;
                        $reference = isset($payment['reference']) && trim((string) $payment['reference']) !== ''
                            ? trim((string) $payment['reference'])
                            : null;

                        $lockedSale->payments()->create([
                            'payment_method' => $payment['payment_method'],
                            'amount' => $payment['amount'],
                            'amount_tendered' => $amountTendered,
                            'reference' => $reference,
                        ]);
                    }
                }

                $this->processStockOut->handle($lockedSale->load('items.product'), 'status', $userId);
                $this->recordSaleCashMovements->handle($lockedSale->load('payments'), 'status', $userId);
            }

            if ($previousStatus === SaleStatus::Completed && $newStatus === SaleStatus::Cancelled) {
                $this->reverseStockOut->handle($lockedSale->load('items'), $userId);
                $this->reverseSaleCashMovements->handle($lockedSale->load('payments'), $userId);
            }

            return $lockedSale;
        });
    }

    /**
     * @param  UpdateSaleInput  $data
     */
    public function __invoke(Sale $sale, array $data, ?int $userId = null): Sale
    {
        return $this->handle($sale, $data, $userId);
    }
}
