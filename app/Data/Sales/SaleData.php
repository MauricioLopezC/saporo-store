<?php

namespace App\Data\Sales;

use App\Data\Shared\OptionData;
use App\Enums\SaleStatus;
use App\Models\Sales\Sale;
use Carbon\CarbonInterface;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Lazy;

class SaleData extends Data
{
    /**
     * @param  Lazy|array<int, SaleItemData>  $items
     * @param  Lazy|array<int, SalePaymentData>  $payments
     */
    public function __construct(
        public int $id,
        public string $sale_number,
        public SaleStatus $status,
        public string $subtotal,
        public string $discount,
        public string $tax,
        public string $total,
        public ?string $notes,
        public ?CarbonInterface $created_at,
        public Lazy|OptionData|null $branch,
        public Lazy|OptionData|null $customer,
        public Lazy|OptionData|null $user,
        /** @var Lazy|array<int, SaleItemData> */
        public Lazy|array $items,
        /** @var Lazy|array<int, SalePaymentData> */
        public Lazy|array $payments,
    ) {}

    public static function fromModel(Sale $sale): self
    {
        return new self(
            id: $sale->id,
            sale_number: $sale->sale_number,
            status: $sale->status,
            subtotal: (string) $sale->subtotal,
            discount: (string) $sale->discount,
            tax: (string) $sale->tax,
            total: (string) $sale->total,
            notes: $sale->notes,
            created_at: $sale->created_at,
            branch: Lazy::whenLoaded(
                'branch',
                $sale,
                fn (): ?OptionData => $sale->branch ? OptionData::from($sale->branch) : null,
            ),
            customer: Lazy::whenLoaded(
                'customer',
                $sale,
                fn (): ?OptionData => $sale->customer ? OptionData::from($sale->customer) : null,
            ),
            user: Lazy::whenLoaded(
                'user',
                $sale,
                fn (): ?OptionData => $sale->user ? OptionData::from($sale->user) : null,
            ),
            items: Lazy::whenLoaded(
                'items',
                $sale,
                fn (): array => SaleItemData::collect($sale->items)->all(),
            ),
            payments: Lazy::whenLoaded(
                'payments',
                $sale,
                fn (): array => SalePaymentData::collect($sale->payments)->all(),
            ),
        );
    }
}
