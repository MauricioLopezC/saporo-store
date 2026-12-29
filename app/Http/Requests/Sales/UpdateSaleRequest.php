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

                if ($sale->status !== SaleStatus::Pending || $this->input('status') !== SaleStatus::Completed->value) {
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
}
