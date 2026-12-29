<?php

namespace App\Enums;

enum PaymentMethod: string
{
    case Cash = 'CASH';
    case DebitCard = 'DEBIT_CARD';
    case CreditCard = 'CREDIT_CARD';
    case BankTransfer = 'BANK_TRANSFER';
    case Other = 'OTHER';

    public function label(): string
    {
        return match ($this) {
            self::Cash => 'Efectivo',
            self::DebitCard => 'Débito',
            self::CreditCard => 'Crédito',
            self::BankTransfer => 'Transferencia',
            self::Other => 'Otro',
        };
    }
}
