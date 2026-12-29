<?php

namespace App\Data\CashRegister;

use App\Enums\PaymentMethod;
use Spatie\LaravelData\Data;

class CashRegisterMethodTotalData extends Data
{
    public function __construct(
        public PaymentMethod $payment_method,
        public string $payment_method_label,
        public string $total,
    ) {}
}
