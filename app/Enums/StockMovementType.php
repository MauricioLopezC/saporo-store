<?php

namespace App\Enums;

enum StockMovementType: string
{
    case In = 'IN';
    case Out = 'OUT';
    case Adjustment = 'ADJUSTMENT';
    case TransferOut = 'TRANSFER_OUT';
    case TransferIn = 'TRANSFER_IN';

    public function label(): string
    {
        return match ($this) {
            self::In => 'Entrada',
            self::Out => 'Salida',
            self::Adjustment => 'Ajuste',
            self::TransferOut => 'Transferencia salida',
            self::TransferIn => 'Transferencia entrada',
        };
    }

    public function isPositive(): bool
    {
        return in_array($this, [self::In, self::TransferIn], true);
    }

    public function isNegative(): bool
    {
        return in_array($this, [self::Out, self::TransferOut], true);
    }

    public function allowsManualCreation(): bool
    {
        return in_array($this, [self::In, self::Out, self::Adjustment], true);
    }
}
