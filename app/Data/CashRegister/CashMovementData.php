<?php

namespace App\Data\CashRegister;

use App\Data\Shared\OptionData;
use App\Enums\CashMovementType;
use App\Enums\PaymentMethod;
use App\Models\CashRegister\CashMovement;
use Carbon\CarbonInterface;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Lazy;

class CashMovementData extends Data
{
    public function __construct(
        public int $id,
        public CashMovementType $type,
        public string $type_label,
        public bool $is_inflow,
        public PaymentMethod $payment_method,
        public string $payment_method_label,
        public string $amount,
        public string $description,
        public ?int $sale_id,
        public ?string $sale_number,
        public Lazy|OptionData|null $user,
        public ?CarbonInterface $created_at,
    ) {}

    public static function fromModel(CashMovement $movement): self
    {
        return new self(
            id: $movement->id,
            type: $movement->type,
            type_label: $movement->type->label(),
            is_inflow: $movement->type->isInflow(),
            payment_method: $movement->payment_method,
            payment_method_label: $movement->payment_method->label(),
            amount: (string) $movement->amount,
            description: $movement->description,
            sale_id: $movement->sale_id,
            sale_number: $movement->relationLoaded('sale') ? $movement->sale?->sale_number : null,
            user: Lazy::whenLoaded(
                'user',
                $movement,
                fn (): ?OptionData => $movement->user ? OptionData::from($movement->user) : null,
            ),
            created_at: $movement->created_at,
        );
    }
}
