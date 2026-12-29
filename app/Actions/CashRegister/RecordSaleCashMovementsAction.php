<?php

namespace App\Actions\CashRegister;

use App\Enums\CashMovementType;
use App\Models\CashRegister\CashRegister;
use App\Models\Sales\Sale;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

class RecordSaleCashMovementsAction
{
    public function handle(Sale $sale, string $errorKey = 'branch_id', ?int $userId = null): void
    {
        $cashRegister = CashRegister::query()
            ->open()
            ->forBranch($sale->branch_id)
            ->lockForUpdate()
            ->first();

        if (! $cashRegister) {
            throw ValidationException::withMessages([
                $errorKey => 'No hay una caja abierta para esta sucursal. Abre una caja antes de completar la venta.',
            ]);
        }

        $sale->loadMissing('payments');

        foreach ($sale->payments as $payment) {
            $cashRegister->movements()->create([
                'user_id' => $userId ?? Auth::id() ?? $sale->user_id,
                'type' => CashMovementType::Sale,
                'payment_method' => $payment->payment_method,
                'amount' => $payment->amount,
                'sale_id' => $sale->id,
                'description' => "Venta {$sale->sale_number}",
            ]);
        }
    }

    public function __invoke(Sale $sale, string $errorKey = 'branch_id', ?int $userId = null): void
    {
        $this->handle($sale, $errorKey, $userId);
    }
}
