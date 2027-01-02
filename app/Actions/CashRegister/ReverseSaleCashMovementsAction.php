<?php

namespace App\Actions\CashRegister;

use App\Enums\CashMovementType;
use App\Models\CashRegister\CashRegister;
use App\Models\Sales\Sale;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

class ReverseSaleCashMovementsAction
{
    public function handle(Sale $sale, ?int $userId = null): void
    {
        $sale->loadMissing('payments');

        if ($sale->payments->isEmpty()) {
            return;
        }

        $cashRegister = CashRegister::query()
            ->open()
            ->forBranch($sale->branch_id)
            ->lockForUpdate()
            ->first();

        if (! $cashRegister) {
            throw ValidationException::withMessages([
                'status' => 'No hay una caja abierta para esta sucursal. Abrí una caja para registrar la devolución de la venta.',
            ]);
        }

        foreach ($sale->payments as $payment) {
            $cashRegister->movements()->create([
                'user_id' => $userId ?? Auth::id() ?? $sale->user_id,
                'type' => CashMovementType::SaleRefund,
                'payment_method' => $payment->payment_method,
                'amount' => $payment->amount,
                'sale_id' => $sale->id,
                'description' => "Anulación venta {$sale->sale_number}",
            ]);
        }
    }

    public function __invoke(Sale $sale, ?int $userId = null): void
    {
        $this->handle($sale, $userId);
    }
}
