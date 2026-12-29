<?php

namespace App\Http\Requests\Sales;

use App\Actions\Sales\CreateSaleAction;
use App\Enums\PaymentMethod;
use App\Enums\SaleStatus;
use App\Models\CashRegister\CashRegister;
use App\Models\Catalog\Product;
use App\Models\Inventory\ProductStock;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * @phpstan-import-type CreateSaleInput from CreateSaleAction
 *
 * @phpstan-method CreateSaleInput validated($key = null, $default = null)
 */
class StoreSaleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'branch_id' => ['required', 'integer', 'exists:branches,id'],
            'customer_id' => ['nullable', 'integer', 'exists:customers,id'],
            'status' => ['required', 'string', 'in:PENDING,COMPLETED'],
            'discount' => ['nullable', 'numeric', 'min:0'],
            'tax' => ['nullable', 'numeric', 'min:0'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['required', 'integer', 'exists:products,id'],
            'items.*.quantity' => ['required', 'numeric', 'min:0.001'],
            'items.*.unit_price' => ['required', 'numeric', 'min:0'],
            'items.*.discount' => ['nullable', 'numeric', 'min:0'],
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
                $items = $this->input('items');
                $items = is_array($items) ? array_filter($items, is_array(...)) : [];

                if ($items === []) {
                    return;
                }

                $productIds = collect($items)
                    ->pluck('product_id')
                    ->filter(fn ($id) => is_numeric($id))
                    ->map(fn ($id) => (int) $id)
                    ->unique()
                    ->values();

                if ($productIds->isNotEmpty()) {
                    $products = Product::query()
                        ->whereIn('id', $productIds)
                        ->get(['id', 'name', 'unit'])
                        ->keyBy('id');

                    foreach ($items as $index => $item) {
                        $productId = $item['product_id'] ?? null;
                        $quantity = $item['quantity'] ?? null;

                        if (! is_numeric($productId) || ! is_numeric($quantity)) {
                            continue;
                        }

                        $product = $products->get((int) $productId);

                        if ($product?->unit?->isInteger() && floor((float) $quantity) != (float) $quantity) {
                            $validator->errors()->add(
                                "items.{$index}.quantity",
                                "La cantidad para '{$product->unit->label()}' debe ser un número entero."
                            );
                        }
                    }
                }

                $payments = $this->input('payments');
                $payments = is_array($payments) ? array_filter($payments, is_array(...)) : [];
                $isCompleted = $this->input('status') === SaleStatus::Completed->value;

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

                if (! $isCompleted) {
                    return;
                }

                if (
                    is_numeric($this->input('branch_id'))
                    && ! CashRegister::query()->open()->forBranch((int) $this->input('branch_id'))->exists()
                ) {
                    $validator->errors()->add(
                        'branch_id',
                        'No hay una caja abierta para esta sucursal. Abre una caja antes de completar la venta.'
                    );
                }

                if ($payments === []) {
                    $validator->errors()->add(
                        'payments',
                        'Debe registrar al menos un medio de pago para completar la venta.'
                    );
                } else {
                    $itemsSubtotal = collect($items)->sum(function (array $item): float {
                        $unitPrice = is_numeric($item['unit_price'] ?? null) ? (float) $item['unit_price'] : 0.0;
                        $itemDiscount = is_numeric($item['discount'] ?? null) ? (float) $item['discount'] : 0.0;
                        $quantity = is_numeric($item['quantity'] ?? null) ? (float) $item['quantity'] : 0.0;

                        return round(($unitPrice - $itemDiscount) * $quantity, 2);
                    });

                    $discount = is_numeric($this->input('discount')) ? (float) $this->input('discount') : 0.0;
                    $tax = is_numeric($this->input('tax')) ? (float) $this->input('tax') : 0.0;
                    $expectedTotal = round($itemsSubtotal - $discount + $tax, 2);

                    $paymentsSum = round(
                        collect($payments)->sum(fn (array $p): float => is_numeric($p['amount'] ?? null) ? (float) $p['amount'] : 0.0),
                        2
                    );

                    if (abs($paymentsSum - $expectedTotal) > 0.009) {
                        $formattedSum = number_format($paymentsSum, 2, '.', '');
                        $formattedTotal = number_format($expectedTotal, 2, '.', '');

                        $validator->errors()->add(
                            'payments',
                            "La suma de los pagos (\${$formattedSum}) debe coincidir con el total de la venta (\${$formattedTotal})."
                        );
                    }
                }

                if ($productIds->isEmpty() || ! is_numeric($this->input('branch_id'))) {
                    return;
                }

                $stocks = ProductStock::query()
                    ->where('branch_id', (int) $this->input('branch_id'))
                    ->whereIn('product_id', $productIds)
                    ->get(['product_id', 'stock'])
                    ->keyBy('product_id');

                $accumulated = [];

                foreach ($items as $index => $item) {
                    $productId = $item['product_id'] ?? null;
                    $quantity = $item['quantity'] ?? null;

                    if (! is_numeric($productId) || ! is_numeric($quantity)) {
                        continue;
                    }

                    $id = (int) $productId;
                    $available = (float) ($stocks->get($id)->stock ?? 0);
                    $accumulated[$id] = ($accumulated[$id] ?? 0.0) + (float) $quantity;

                    if ($accumulated[$id] > $available) {
                        $validator->errors()->add(
                            "items.{$index}.quantity",
                            "Stock insuficiente. Disponible: {$available}"
                        );
                    }
                }
            },
        ];
    }
}
