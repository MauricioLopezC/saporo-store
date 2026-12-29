<?php

namespace App\Actions\CashRegister;

use App\Enums\CashRegisterStatus;
use App\Models\Branches\Branch;
use App\Models\CashRegister\CashRegister;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class OpenCashRegisterAction
{
    /**
     * @param array{
     *     branch_id: int,
     *     opening_amount: float,
     *     notes?: string|null,
     * } $data
     */
    public function handle(array $data, ?int $userId = null): CashRegister
    {
        return DB::transaction(function () use ($data, $userId): CashRegister {
            Branch::query()
                ->whereKey($data['branch_id'])
                ->lockForUpdate()
                ->firstOrFail();

            $alreadyOpen = CashRegister::query()
                ->open()
                ->forBranch($data['branch_id'])
                ->lockForUpdate()
                ->exists();

            if ($alreadyOpen) {
                throw ValidationException::withMessages([
                    'branch_id' => 'Esta sucursal ya tiene una caja abierta.',
                ]);
            }

            return CashRegister::create([
                'branch_id' => $data['branch_id'],
                'opened_by_user_id' => $userId ?? Auth::id(),
                'status' => CashRegisterStatus::Open,
                'opening_amount' => $data['opening_amount'],
                'opened_at' => now(),
                'notes' => isset($data['notes']) && trim((string) $data['notes']) !== ''
                    ? trim((string) $data['notes'])
                    : null,
            ]);
        });
    }

    /**
     * @param array{
     *     branch_id: int,
     *     opening_amount: float,
     *     notes?: string|null,
     * } $data
     */
    public function __invoke(array $data, ?int $userId = null): CashRegister
    {
        return $this->handle($data, $userId);
    }
}
