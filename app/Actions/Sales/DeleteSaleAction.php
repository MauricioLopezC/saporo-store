<?php

namespace App\Actions\Sales;

use App\Actions\CashRegister\ReverseSaleCashMovementsAction;
use App\Actions\Inventory\ReverseSaleStockOutAction;
use App\Enums\SaleStatus;
use App\Models\Sales\Sale;
use Illuminate\Support\Facades\DB;

class DeleteSaleAction
{
    public function __construct(
        private readonly ReverseSaleStockOutAction $reverseStockOut,
        private readonly ReverseSaleCashMovementsAction $reverseSaleCashMovements,
    ) {}

    public function handle(Sale $sale): bool
    {
        return DB::transaction(function () use ($sale) {
            if ($sale->status === SaleStatus::Completed) {
                $this->reverseStockOut->handle($sale->loadMissing('items'));
                $this->reverseSaleCashMovements->handle($sale->loadMissing('payments'));
            }

            return (bool) $sale->delete();
        });
    }

    public function __invoke(Sale $sale): bool
    {
        return $this->handle($sale);
    }
}
