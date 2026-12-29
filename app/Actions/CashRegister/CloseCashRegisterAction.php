<?php

namespace App\Actions\CashRegister;

use App\Enums\CashRegisterStatus;
use App\Models\CashRegister\CashRegister;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * @phpstan-type CloseCashRegisterInput array{
 *     actual_closing_amount: float|int|numeric-string,
 *     notes?: string|null,
 * }
 */
class CloseCashRegisterAction
{
    public function __construct(
        private readonly CalculateCashRegisterSummaryAction $calculateSummary,
    ) {}

    /**
     * @param  CloseCashRegisterInput  $data
     */
    public function handle(CashRegister $cashRegister, array $data, ?int $userId = null): CashRegister
    {
        return DB::transaction(function () use ($cashRegister, $data, $userId): CashRegister {
            $lockedRegister = CashRegister::query()
                ->whereKey($cashRegister->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedRegister->status !== CashRegisterStatus::Open) {
                throw ValidationException::withMessages([
                    'actual_closing_amount' => 'Esta caja ya se encuentra cerrada.',
                ]);
            }

            $summary = $this->calculateSummary->handle($lockedRegister->load('movements'));
            $expected = (float) $summary->expected_cash;
            $actual = round((float) $data['actual_closing_amount'], 2);
            $difference = round($actual - $expected, 2);

            $closingNotes = isset($data['notes']) && trim((string) $data['notes']) !== ''
                ? trim((string) $data['notes'])
                : $lockedRegister->notes;

            $lockedRegister->update([
                'status' => CashRegisterStatus::Closed,
                'closed_by_user_id' => $userId ?? Auth::id(),
                'expected_closing_amount' => $expected,
                'actual_closing_amount' => $actual,
                'difference' => $difference,
                'closed_at' => now(),
                'notes' => $closingNotes,
            ]);

            return $lockedRegister->refresh();
        });
    }

    /**
     * @param  CloseCashRegisterInput  $data
     */
    public function __invoke(CashRegister $cashRegister, array $data, ?int $userId = null): CashRegister
    {
        return $this->handle($cashRegister, $data, $userId);
    }
}
