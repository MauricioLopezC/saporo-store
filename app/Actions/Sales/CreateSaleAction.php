<?php

namespace App\Actions\Sales;

use App\Actions\CashRegister\RecordSaleCashMovementsAction;
use App\Actions\Inventory\ProcessSaleStockOutAction;
use App\Enums\PaymentMethod;
use App\Enums\SaleStatus;
use App\Models\Sales\Sale;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * @phpstan-type CreateSaleInput array{
 *     branch_id: int|numeric-string,
 *     customer_id?: int|numeric-string|null,
 *     status: string,
 *     discount?: float|int|numeric-string|null,
 *     tax?: float|int|numeric-string|null,
 *     notes?: string|null,
 *     items: array<array{product_id: int|numeric-string, quantity: float|int|numeric-string, unit_price: float|int|numeric-string, discount?: float|int|numeric-string|null}>,
 *     payments?: array<array{payment_method: string, amount: float|int|numeric-string, amount_tendered?: float|int|numeric-string|null, reference?: string|null}>|null,
 * }
 */
class CreateSaleAction
{
    public function __construct(
        private readonly ProcessSaleStockOutAction $processStockOut,
        private readonly GenerateSaleNumberAction $generateSaleNumber,
        private readonly RecordSaleCashMovementsAction $recordSaleCashMovements,
    ) {}

    /**
     * @param  CreateSaleInput  $data
     */
    public function handle(array $data, ?int $userId = null): Sale
    {
        return DB::transaction(function () use ($data, $userId) {
            $saleNumber = $this->generateSaleNumber->handle((int) $data['branch_id']);

            $itemSubtotals = collect($data['items'])->map(function (array $item): array {
                $quantity = (float) $item['quantity'];
                $unitPrice = (float) $item['unit_price'];
                $discount = (float) ($item['discount'] ?? 0);

                return [
                    'product_id' => (int) $item['product_id'],
                    'quantity' => $quantity,
                    'unit_price' => $unitPrice,
                    'discount' => $discount,
                    'subtotal' => round(($unitPrice - $discount) * $quantity, 2),
                ];
            });

            $subtotal = $itemSubtotals->sum(fn (array $item): float => $item['subtotal']);
            $discount = $data['discount'] ?? 0;
            $tax = $data['tax'] ?? 0;
            $total = $subtotal - $discount + $tax;

            $sale = Sale::create([
                'sale_number' => $saleNumber,
                'branch_id' => $data['branch_id'],
                'customer_id' => $data['customer_id'] ?? null,
                'user_id' => $userId ?? Auth::id(),
                'status' => $data['status'],
                'subtotal' => $subtotal,
                'discount' => $discount,
                'tax' => $tax,
                'total' => $total,
                'notes' => $data['notes'] ?? null,
            ]);

            foreach ($itemSubtotals as $item) {
                $sale->items()->create($item);
            }

            foreach ($data['payments'] ?? [] as $payment) {
                $isCash = $payment['payment_method'] === PaymentMethod::Cash->value;
                $amountTendered = $isCash ? ($payment['amount_tendered'] ?? null) : null;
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

            if ($sale->status === SaleStatus::Completed) {
                $actorId = $userId ?? Auth::user()?->id;
                $this->processStockOut->handle($sale, userId: $actorId);
                $this->recordSaleCashMovements->handle($sale, userId: $actorId);
            }

            return $sale;
        });
    }

    /**
     * @param  CreateSaleInput  $data
     */
    public function __invoke(array $data, ?int $userId = null): Sale
    {
        return $this->handle($data, $userId);
    }
}
