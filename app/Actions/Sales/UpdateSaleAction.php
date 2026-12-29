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

class UpdateSaleAction
{
    public function __construct(
        private readonly ProcessSaleStockOutAction $processStockOut,
        private readonly ReverseSaleStockOutAction $reverseStockOut,
        private readonly RecordSaleCashMovementsAction $recordSaleCashMovements,
        private readonly ReverseSaleCashMovementsAction $reverseSaleCashMovements,
    ) {}

    /**
     * @param array{
     *     status: string,
     *     discount?: float,
     *     tax?: float,
     *     notes?: string|null,
     *     payments?: array<array{payment_method: string, amount: float, amount_tendered?: float|null, reference?: string|null}>,
     * } $data
     */
    public function handle(Sale $sale, array $data, ?int $userId = null): Sale
    {
        return DB::transaction(function () use ($sale, $data, $userId) {
            $previousStatus = $sale->status;

            $discount = $data['discount'] ?? $sale->discount;
            $tax = $data['tax'] ?? $sale->tax;
            $total = $sale->subtotal - $discount + $tax;

            $sale->update([
                'status' => $data['status'],
                'discount' => $discount,
                'tax' => $tax,
                'total' => $total,
                'notes' => $data['notes'] ?? null,
            ]);

            $newStatus = $sale->fresh()->status;

            if ($previousStatus === SaleStatus::Pending && $newStatus === SaleStatus::Completed) {
                if (! empty($data['payments'])) {
                    $sale->payments()->delete();

                    foreach ($data['payments'] as $payment) {
                        $isCash = $payment['payment_method'] === PaymentMethod::Cash->value;
                        $amountTendered = $isCash && isset($payment['amount_tendered']) && $payment['amount_tendered'] !== ''
                            ? $payment['amount_tendered']
                            : null;
                        $reference = isset($payment['reference']) && trim((string) $payment['reference']) !== ''
                            ? trim((string) $payment['reference'])
                            : null;

                        $sale->payments()->create([
                            'payment_method' => $payment['payment_method'],
                            'amount' => $payment['amount'],
                            'amount_tendered' => $amountTendered,
                            'reference' => $reference,
                        ]);
                    }
                }

                $this->processStockOut->handle($sale->load('items.product'), 'status', $userId);
                $this->recordSaleCashMovements->handle($sale->load('payments'), 'status', $userId);
            }

            if ($previousStatus === SaleStatus::Completed && $newStatus === SaleStatus::Cancelled) {
                $this->reverseStockOut->handle($sale->load('items'), $userId);
                $this->reverseSaleCashMovements->handle($sale->load('payments'), $userId);
            }

            return $sale;
        });
    }

    /**
     * @param array{
     *     status: string,
     *     discount?: float,
     *     tax?: float,
     *     notes?: string|null,
     *     payments?: array<array{payment_method: string, amount: float, amount_tendered?: float|null, reference?: string|null}>,
     * } $data
     */
    public function __invoke(Sale $sale, array $data, ?int $userId = null): Sale
    {
        return $this->handle($sale, $data, $userId);
    }
}
