<?php

namespace App\Data\CashRegister;

use Spatie\LaravelData\Data;

class CashRegisterSummaryData extends Data
{
    /**
     * @param  array<int, CashRegisterMethodTotalData>  $totals_by_method
     */
    public function __construct(
        public string $opening_amount,
        public string $expected_cash,
        public string $total_sales,
        public string $total_refunds,
        public string $total_incomes,
        public string $total_expenses,
        public string $total_withdrawals,
        /** @var array<int, CashRegisterMethodTotalData> */
        public array $totals_by_method,
    ) {}
}
