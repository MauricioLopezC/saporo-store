<?php

namespace App\Actions\Sales;

use App\Actions\Inventory\ProcessSaleStockOutAction;
use App\Enums\SaleStatus;
use App\Models\Sales\Sale;
use Illuminate\Support\Facades\DB;

class UpdateSaleAction
{
    public function __construct(
        private readonly ProcessSaleStockOutAction $processStockOut,
    ) {}

    /**
     * @param array{
     *     status: string,
     *     discount?: float,
     *     tax?: float,
     *     notes?: string|null,
     * } $data
     */
    public function handle(Sale $sale, array $data): Sale
    {
        return DB::transaction(function () use ($sale, $data) {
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

            if ($previousStatus === SaleStatus::Pending && $sale->fresh()->status === SaleStatus::Completed) {
                $this->processStockOut->handle($sale->load('items.product'), 'status');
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
     * } $data
     */
    public function __invoke(Sale $sale, array $data): Sale
    {
        return $this->handle($sale, $data);
    }
}
