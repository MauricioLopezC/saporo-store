<?php

namespace App\Data\Sales;

use App\Enums\PaymentMethod;
use App\Models\Sales\SalePayment;
use Spatie\LaravelData\Data;

class SalePaymentData extends Data
{
    public function __construct(
        public int $id,
        public PaymentMethod $payment_method,
        public string $payment_method_label,
        public string $amount,
        public ?string $amount_tendered,
        public ?string $change_amount,
        public ?string $reference,
    ) {}

    public static function fromModel(SalePayment $payment): self
    {
        $changeAmount = null;

        if ($payment->payment_method === PaymentMethod::Cash && $payment->amount_tendered !== null) {
            $change = max(0, round((float) $payment->amount_tendered - (float) $payment->amount, 2));
            $changeAmount = number_format($change, 2, '.', '');
        }

        return new self(
            id: $payment->id,
            payment_method: $payment->payment_method,
            payment_method_label: $payment->payment_method->label(),
            amount: (string) $payment->amount,
            amount_tendered: $payment->amount_tendered !== null ? (string) $payment->amount_tendered : null,
            change_amount: $changeAmount,
            reference: $payment->reference,
        );
    }
}
