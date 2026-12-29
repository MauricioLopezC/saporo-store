<?php

namespace App\Actions\CashRegister;

use App\Enums\CashMovementType;
use App\Enums\CashRegisterStatus;
use App\Enums\PaymentMethod;
use App\Models\CashRegister\CashMovement;
use App\Models\CashRegister\CashRegister;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RecordCashMovementAction
{
    /**
     * @param array{
     *     type: string,
     *     payment_method?: string,
     *     amount: float,
     *     description: string,
     * } $data
     */
    public function handle(CashRegister $cashRegister, array $data, ?int $userId = null): CashMovement
    {
        return DB::transaction(function () use ($cashRegister, $data, $userId): CashMovement {
            $lockedRegister = CashRegister::query()
                ->whereKey($cashRegister->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedRegister->status !== CashRegisterStatus::Open) {
                throw ValidationException::withMessages([
                    'amount' => 'No se pueden registrar movimientos en una caja cerrada.',
                ]);
            }

            $type = CashMovementType::from($data['type']);

            if (! $type->isManual()) {
                throw ValidationException::withMessages([
                    'type' => 'El tipo de movimiento no es válido para registro manual.',
                ]);
            }

            return $lockedRegister->movements()->create([
                'user_id' => $userId ?? Auth::id(),
                'type' => $type,
                'payment_method' => PaymentMethod::from($data['payment_method'] ?? PaymentMethod::Cash->value),
                'amount' => $data['amount'],
                'description' => trim($data['description']),
            ]);
        });
    }

    /**
     * @param array{
     *     type: string,
     *     payment_method?: string,
     *     amount: float,
     *     description: string,
     * } $data
     */
    public function __invoke(CashRegister $cashRegister, array $data, ?int $userId = null): CashMovement
    {
        return $this->handle($cashRegister, $data, $userId);
    }
}
