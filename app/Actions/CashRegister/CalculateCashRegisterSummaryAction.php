<?php

namespace App\Actions\CashRegister;

use App\Data\CashRegister\CashRegisterMethodTotalData;
use App\Data\CashRegister\CashRegisterSummaryData;
use App\Enums\CashMovementType;
use App\Enums\PaymentMethod;
use App\Models\CashRegister\CashRegister;

class CalculateCashRegisterSummaryAction
{
    public function handle(CashRegister $cashRegister): CashRegisterSummaryData
    {
        $cashRegister->loadMissing('movements');

        $openingAmount = (float) $cashRegister->opening_amount;
        $expectedCash = $openingAmount;
        $totalSales = 0.0;
        $totalRefunds = 0.0;
        $totalIncomes = 0.0;
        $totalExpenses = 0.0;
        $totalWithdrawals = 0.0;

        /** @var array<string, float> $methodTotals */
        $methodTotals = [];
        foreach (PaymentMethod::cases() as $method) {
            $methodTotals[$method->value] = 0.0;
        }

        foreach ($cashRegister->movements as $movement) {
            $amount = (float) $movement->amount;
            $signed = $movement->type->isInflow() ? $amount : -$amount;

            if ($movement->payment_method === PaymentMethod::Cash) {
                $expectedCash += $signed;
            }

            match ($movement->type) {
                CashMovementType::Sale => $totalSales += $amount,
                CashMovementType::SaleRefund => $totalRefunds += $amount,
                CashMovementType::Income => $totalIncomes += $amount,
                CashMovementType::Expense => $totalExpenses += $amount,
                CashMovementType::Withdrawal => $totalWithdrawals += $amount,
            };

            if (in_array($movement->type, [CashMovementType::Sale, CashMovementType::SaleRefund], true)) {
                $methodTotals[$movement->payment_method->value] += $signed;
            }
        }

        $totalsByMethod = array_map(
            fn (PaymentMethod $method): CashRegisterMethodTotalData => new CashRegisterMethodTotalData(
                payment_method: $method,
                payment_method_label: $method->label(),
                total: number_format(round($methodTotals[$method->value], 2), 2, '.', ''),
            ),
            PaymentMethod::cases(),
        );

        return new CashRegisterSummaryData(
            opening_amount: number_format(round($openingAmount, 2), 2, '.', ''),
            expected_cash: number_format(round($expectedCash, 2), 2, '.', ''),
            total_sales: number_format(round($totalSales, 2), 2, '.', ''),
            total_refunds: number_format(round($totalRefunds, 2), 2, '.', ''),
            total_incomes: number_format(round($totalIncomes, 2), 2, '.', ''),
            total_expenses: number_format(round($totalExpenses, 2), 2, '.', ''),
            total_withdrawals: number_format(round($totalWithdrawals, 2), 2, '.', ''),
            totals_by_method: $totalsByMethod,
        );
    }

    public function __invoke(CashRegister $cashRegister): CashRegisterSummaryData
    {
        return $this->handle($cashRegister);
    }
}
