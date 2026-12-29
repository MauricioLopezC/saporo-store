<?php

namespace App\Enums;

enum CashMovementType: string
{
    case Sale = 'SALE';
    case SaleRefund = 'SALE_REFUND';
    case Income = 'INCOME';
    case Expense = 'EXPENSE';
    case Withdrawal = 'WITHDRAWAL';

    public function label(): string
    {
        return match ($this) {
            self::Sale => 'Venta',
            self::SaleRefund => 'Anulación de venta',
            self::Income => 'Ingreso manual',
            self::Expense => 'Gasto menor',
            self::Withdrawal => 'Retiro de caja',
        };
    }

    public function isInflow(): bool
    {
        return in_array($this, [self::Sale, self::Income], true);
    }

    public function isManual(): bool
    {
        return in_array($this, [self::Income, self::Expense, self::Withdrawal], true);
    }

    /**
     * @return array<int, self>
     */
    public static function manualCases(): array
    {
        return [self::Income, self::Expense, self::Withdrawal];
    }
}
