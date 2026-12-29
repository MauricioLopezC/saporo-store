<?php

namespace App\Enums;

enum PurchaseStatus: string
{
    case Draft = 'DRAFT';
    case Ordered = 'ORDERED';
    case Received = 'RECEIVED';
    case Cancelled = 'CANCELLED';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Borrador',
            self::Ordered => 'Ordenada',
            self::Received => 'Recibida',
            self::Cancelled => 'Cancelada',
        };
    }

    public function isEditable(): bool
    {
        return match ($this) {
            self::Draft, self::Ordered => true,
            self::Received, self::Cancelled => false,
        };
    }

    public function isReceivable(): bool
    {
        return match ($this) {
            self::Draft, self::Ordered => true,
            self::Received, self::Cancelled => false,
        };
    }

    public function isDeletable(): bool
    {
        return match ($this) {
            self::Draft, self::Cancelled => true,
            self::Ordered, self::Received => false,
        };
    }
}
