<?php

namespace App\Http\Requests\Sales;

use App\Actions\Sales\UpdateSaleAction;
use App\Enums\PaymentMethod;
use App\Enums\SaleStatus;
use App\Models\CashRegister\CashRegister;
use App\Models\Inventory\ProductStock;
use App\Models\Sales\Sale;
use App\Models\Sales\SaleItem;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * @phpstan-import-type UpdateSaleInput from UpdateSaleAction
 *
 * @phpstan-method UpdateSaleInput validated($key = null, $default = null)
 */
class UpdateSaleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('update', $this->route('sale')) ?? false;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'status' => [
                'required',
                'string',
                'in:PENDING,COMPLETED,CANCELLED',
                function (string $attribute, mixed $value, Closure $fail): void {
                    /** @var Sale $sale */
                    $sale = $this->route('sale');

                    if ($sale->status === SaleStatus::Cancelled && $value !== SaleStatus::Cancelled->value) {
                        $fail('No se puede cambiar el estado de una venta cancelada.');

                        return;
                    }

                    if ($sale->status === SaleStatus::Completed && $value === SaleStatus::Pending->value) {
                        $fail('No se puede volver a pendiente una venta completada.');

                        return;
                    }

                    if ($value !== SaleStatus::Completed->value || $sale->status !== SaleStatus::Pending) {
                        return;
                    }

                    $sale->loadMissing('items.product');

                    $quantitiesByProduct = $sale->items
                        ->groupBy('product_id')
                        ->map(fn ($items): float => round($items->sum(fn (SaleItem $item): float => (float) $item->quantity), 3));

                    if ($quantitiesByProduct->isEmpty()) {
                        return;
                    }

                    $stocks = ProductStock::query()
                        ->where('branch_id', $sale->branch_id)
                        ->whereIn('product_id', $quantitiesByProduct->keys())
                        ->get(['product_id', 'stock'])
                        ->keyBy('product_id');

                    foreach ($quantitiesByProduct as $productId => $totalQuantity) {
                        $available = (float) ($stocks->get($productId)->stock ?? 0);

                        if ($totalQuantity > $available) {
                            $item = $sale->items->firstWhere('product_id', $productId);
                            $productName = $item->product->name ?? "Producto #{$productId}";
                            $fail("Stock insuficiente para '{$productName}'. Disponible: {$available}");

                            return;
                        }
                    }
                },
            ],
            'discount' => ['nullable', 'numeric', 'min:0'],
            'tax' => ['nullable', 'numeric', 'min:0'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'payments' => ['nullable', 'array'],
            'payments.*.payment_method' => ['required', Rule::enum(PaymentMethod::class)],
            'payments.*.amount' => ['required', 'numeric', 'gt:0'],
            'payments.*.amount_tendered' => ['nullable', 'numeric', 'min:0'],
            'payments.*.reference' => ['nullable', 'string', 'max:100'],
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                /** @var Sale $sale */
                $sale = $this->route('sale');

                $payments = $this->input('payments');
                $payments = is_array($payments) ? array_filter($payments, is_array(...)) : [];

                if ($sale->status === SaleStatus::Completed || $sale->status === SaleStatus::Cancelled) {
                    $statusLabel = $sale->status === SaleStatus::Completed ? 'completada' : 'anulada';

                    $rawDiscount = $this->input('discount');
                    if (
                        $rawDiscount !== null
                        && $rawDiscount !== ''
                        && is_numeric($rawDiscount)
                        && abs(round((float) $rawDiscount, 2) - round((float) $sale->discount, 2)) > 0.009
                    ) {
                        $validator->errors()->add(
                            'discount',
                            "No se puede modificar el descuento de una venta {$statusLabel}."
                        );
                    }

                    $rawTax = $this->input('tax');
                    if (
                        $rawTax !== null
                        && $rawTax !== ''
                        && is_numeric($rawTax)
                        && abs(round((float) $rawTax, 2) - round((float) $sale->tax, 2)) > 0.009
                    ) {
                        $validator->errors()->add(
                            'tax',
                            "No se puede modificar el impuesto de una venta {$statusLabel}."
                        );
                    }

                    if ($this->input('payments') !== null && $this->paymentsDifferFromSale($sale, $payments)) {
                        $validator->errors()->add(
                            'payments',
                            "No se pueden modificar los pagos de una venta {$statusLabel}."
                        );
                    }

                    if (
                        $sale->status === SaleStatus::Completed
                        && $this->input('status') === SaleStatus::Cancelled->value
                        && $sale->payments()->exists()
                        && ! CashRegister::query()->open()->forBranch($sale->branch_id)->exists()
                    ) {
                        $validator->errors()->add(
                            'status',
                            'No hay una caja abierta para esta sucursal. Abrí una caja para registrar la devolución de la venta.'
                        );
                    }

                    return;
                }

                foreach ($payments as $index => $payment) {
                    $method = $payment['payment_method'] ?? null;
                    $amount = $payment['amount'] ?? null;
                    $amountTendered = $payment['amount_tendered'] ?? null;

                    if (
                        $method === PaymentMethod::Cash->value
                        && $amountTendered !== null
                        && $amountTendered !== ''
                        && is_numeric($amount)
                        && is_numeric($amountTendered)
                        && (float) $amountTendered < (float) $amount
                    ) {
                        $validator->errors()->add(
                            "payments.{$index}.amount_tendered",
                            'El monto recibido no puede ser menor al importe a pagar.'
                        );
                    }
                }

                if ($this->input('status') !== SaleStatus::Completed->value) {
                    return;
                }

                if (! CashRegister::query()->open()->forBranch($sale->branch_id)->exists()) {
                    $validator->errors()->add(
                        'status',
                        'No hay una caja abierta para esta sucursal. Abre una caja antes de completar la venta.'
                    );
                }

                $discount = is_numeric($this->input('discount')) ? (float) $this->input('discount') : (float) $sale->discount;
                $tax = is_numeric($this->input('tax')) ? (float) $this->input('tax') : (float) $sale->tax;
                $expectedTotal = round((float) $sale->subtotal - $discount + $tax, 2);

                if ($payments !== []) {
                    $paymentsSum = round(
                        collect($payments)->sum(fn (array $p): float => is_numeric($p['amount'] ?? null) ? (float) $p['amount'] : 0.0),
                        2
                    );
                } elseif ($sale->payments()->exists()) {
                    $paymentsSum = round((float) $sale->payments()->sum('amount'), 2);
                } else {
                    $validator->errors()->add(
                        'payments',
                        'Debe registrar al menos un medio de pago para completar la venta.'
                    );

                    return;
                }

                if (abs($paymentsSum - $expectedTotal) > 0.009) {
                    $formattedSum = number_format($paymentsSum, 2, '.', '');
                    $formattedTotal = number_format($expectedTotal, 2, '.', '');

                    $validator->errors()->add(
                        'payments',
                        "La suma de los pagos (\${$formattedSum}) debe coincidir con el total de la venta (\${$formattedTotal})."
                    );
                }
            },
        ];
    }

    /**
     * @param  array<int|string, array<mixed, mixed>>  $payments
     */
    private function paymentsDifferFromSale(Sale $sale, array $payments): bool
    {
        $sale->loadMissing('payments');

        $existing = $sale->payments
            ->map(fn ($payment): array => [
                'payment_method' => $payment->payment_method->value,
                'amount' => round((float) $payment->amount, 2),
                'amount_tendered' => $payment->amount_tendered !== null ? round((float) $payment->amount_tendered, 2) : null,
                'reference' => $payment->reference !== null && trim($payment->reference) !== '' ? trim($payment->reference) : null,
            ])
            ->values()
            ->all();

        $incoming = array_values(array_map(static function (array $payment): array {
            $amountTendered = $payment['amount_tendered'] ?? null;
            $rawReference = $payment['reference'] ?? null;
            $reference = is_string($rawReference) && trim($rawReference) !== ''
                ? trim($rawReference)
                : null;
            $rawMethod = $payment['payment_method'] ?? null;

            return [
                'payment_method' => is_string($rawMethod) ? $rawMethod : '',
                'amount' => is_numeric($payment['amount'] ?? null) ? round((float) $payment['amount'], 2) : null,
                'amount_tendered' => $amountTendered !== null && $amountTendered !== '' && is_numeric($amountTendered)
                    ? round((float) $amountTendered, 2)
                    : null,
                'reference' => $reference,
            ];
        }, $payments));

        return $existing !== $incoming;
    }
}
