<?php

namespace App\Data\CashRegister;

use App\Data\Shared\OptionData;
use App\Enums\CashRegisterStatus;
use App\Models\CashRegister\CashRegister;
use Carbon\CarbonInterface;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Lazy;

class CashRegisterData extends Data
{
    /**
     * @param  Lazy|array<int, CashMovementData>  $movements
     */
    public function __construct(
        public int $id,
        public CashRegisterStatus $status,
        public string $status_label,
        public string $opening_amount,
        public ?string $expected_closing_amount,
        public ?string $actual_closing_amount,
        public ?string $difference,
        public ?CarbonInterface $opened_at,
        public ?CarbonInterface $closed_at,
        public ?string $notes,
        public Lazy|OptionData|null $branch,
        public Lazy|OptionData|null $opened_by,
        public Lazy|OptionData|null $closed_by,
        /** @var Lazy|array<int, CashMovementData> */
        public Lazy|array $movements,
        public ?CashRegisterSummaryData $summary = null,
    ) {}

    public static function fromModel(CashRegister $cashRegister, ?CashRegisterSummaryData $summary = null): self
    {
        return new self(
            id: $cashRegister->id,
            status: $cashRegister->status,
            status_label: $cashRegister->status->label(),
            opening_amount: (string) $cashRegister->opening_amount,
            expected_closing_amount: $cashRegister->expected_closing_amount !== null
                ? (string) $cashRegister->expected_closing_amount
                : null,
            actual_closing_amount: $cashRegister->actual_closing_amount !== null
                ? (string) $cashRegister->actual_closing_amount
                : null,
            difference: $cashRegister->difference !== null
                ? (string) $cashRegister->difference
                : null,
            opened_at: $cashRegister->opened_at,
            closed_at: $cashRegister->closed_at,
            notes: $cashRegister->notes,
            branch: Lazy::whenLoaded(
                'branch',
                $cashRegister,
                fn (): ?OptionData => $cashRegister->branch ? OptionData::from($cashRegister->branch) : null,
            ),
            opened_by: Lazy::whenLoaded(
                'openedBy',
                $cashRegister,
                fn (): ?OptionData => $cashRegister->openedBy ? OptionData::from($cashRegister->openedBy) : null,
            ),
            closed_by: Lazy::whenLoaded(
                'closedBy',
                $cashRegister,
                fn (): ?OptionData => $cashRegister->closedBy ? OptionData::from($cashRegister->closedBy) : null,
            ),
            movements: Lazy::whenLoaded(
                'movements',
                $cashRegister,
                fn (): array => CashMovementData::collect($cashRegister->movements)->all(),
            ),
            summary: $summary,
        );
    }
}
