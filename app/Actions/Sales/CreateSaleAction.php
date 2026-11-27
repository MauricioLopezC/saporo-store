<?php

namespace App\Actions\Sales;

use App\Actions\Inventory\ProcessSaleStockOutAction;
use App\Enums\SaleStatus;
use App\Models\Sales\Sale;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class CreateSaleAction
{
    public function __construct(
        private readonly ProcessSaleStockOutAction $processStockOut,
        private readonly GenerateSaleNumberAction $generateSaleNumber,
    ) {}

    /**
     * @param array{
     *     branch_id: int,
     *     customer_id: int|null,
     *     status: string,
     *     subtotal?: float,
     *     discount?: float,
     *     tax?: float,
     *     notes?: string|null,
     *     items: array<array{product_id: int, quantity: float, unit_price: float, discount?: float}>,
     * } $data
     */
    public function handle(array $data): Sale
    {
        return DB::transaction(function () use ($data) {
            $saleNumber = $this->generateSaleNumber->handle($data['branch_id']);

            $itemSubtotals = collect($data['items'])->map(function ($item) {
                $discount = $item['discount'] ?? 0;
                $subtotal = ($item['unit_price'] - $discount) * $item['quantity'];

                return array_merge($item, ['subtotal' => round($subtotal, 2), 'discount' => $discount]);
            });

            $subtotal = $itemSubtotals->sum('subtotal');
            $discount = $data['discount'] ?? 0;
            $tax = $data['tax'] ?? 0;
            $total = $subtotal - $discount + $tax;

            $sale = Sale::create([
                'sale_number' => $saleNumber,
                'branch_id' => $data['branch_id'],
                'customer_id' => $data['customer_id'] ?? null,
                'user_id' => Auth::id(),
                'status' => $data['status'],
                'subtotal' => $subtotal,
                'discount' => $discount,
                'tax' => $tax,
                'total' => $total,
                'notes' => $data['notes'] ?? null,
            ]);

            foreach ($itemSubtotals as $item) {
                $sale->items()->create([
                    'product_id' => $item['product_id'],
                    'quantity' => $item['quantity'],
                    'unit_price' => $item['unit_price'],
                    'discount' => $item['discount'],
                    'subtotal' => $item['subtotal'],
                ]);
            }

            if ($sale->status === SaleStatus::Completed) {
                $this->processStockOut->handle($sale);
            }

            return $sale;
        });
    }

    /**
     * @param array{
     *     branch_id: int,
     *     customer_id: int|null,
     *     status: string,
     *     subtotal?: float,
     *     discount?: float,
     *     tax?: float,
     *     notes?: string|null,
     *     items: array<array{product_id: int, quantity: float, unit_price: float, discount?: float}>,
     * } $data
     */
    public function __invoke(array $data): Sale
    {
        return $this->handle($data);
    }
}
