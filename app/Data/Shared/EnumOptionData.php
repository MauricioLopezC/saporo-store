<?php

namespace App\Data\Shared;

use App\Enums\CashMovementType;
use App\Enums\CashRegisterStatus;
use App\Enums\PaymentMethod;
use App\Enums\ProductUnit;
use App\Enums\PurchaseStatus;
use App\Enums\SaleStatus;
use App\Enums\StockMovementReason;
use App\Enums\StockMovementType;
use App\Enums\UserRole;
use Spatie\LaravelData\Data;

class EnumOptionData extends Data
{
    public function __construct(
        public string $value,
        public string $label,
    ) {}

    public static function fromEnum(CashMovementType|CashRegisterStatus|PaymentMethod|ProductUnit|PurchaseStatus|SaleStatus|StockMovementReason|StockMovementType|UserRole $enum): self
    {
        return new self(
            value: $enum->value,
            label: $enum->label(),
        );
    }

    /**
     * @param  array<int, CashMovementType|CashRegisterStatus|PaymentMethod|ProductUnit|PurchaseStatus|SaleStatus|StockMovementReason|StockMovementType|UserRole>  $cases
     * @return array<int, self>
     */
    public static function fromCases(array $cases): array
    {
        return array_map(self::fromEnum(...), $cases);
    }
}
