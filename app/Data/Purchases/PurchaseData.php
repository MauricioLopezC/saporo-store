<?php

namespace App\Data\Purchases;

use App\Data\Shared\OptionData;
use App\Enums\PurchaseStatus;
use App\Models\Purchases\Purchase;
use Carbon\CarbonInterface;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Lazy;

class PurchaseData extends Data
{
    /**
     * @param  Lazy|array<int, PurchaseItemData>  $items
     */
    public function __construct(
        public int $id,
        public string $purchase_number,
        public PurchaseStatus $status,
        public string $status_label,
        public ?string $invoice_number,
        public string $total,
        public ?string $notes,
        public ?CarbonInterface $received_at,
        public ?CarbonInterface $created_at,
        public Lazy|OptionData|null $branch,
        public Lazy|OptionData|null $supplier,
        public Lazy|OptionData|null $user,
        /** @var Lazy|array<int, PurchaseItemData> */
        public Lazy|array $items,
    ) {}

    public static function fromModel(Purchase $purchase): self
    {
        return new self(
            id: $purchase->id,
            purchase_number: $purchase->purchase_number,
            status: $purchase->status,
            status_label: $purchase->status->label(),
            invoice_number: $purchase->invoice_number,
            total: (string) $purchase->total,
            notes: $purchase->notes,
            received_at: $purchase->received_at,
            created_at: $purchase->created_at,
            branch: Lazy::whenLoaded(
                'branch',
                $purchase,
                fn (): ?OptionData => $purchase->branch ? OptionData::from($purchase->branch) : null,
            ),
            supplier: Lazy::whenLoaded(
                'supplier',
                $purchase,
                fn (): ?OptionData => $purchase->supplier ? OptionData::from($purchase->supplier) : null,
            ),
            user: Lazy::whenLoaded(
                'user',
                $purchase,
                fn (): ?OptionData => $purchase->user ? OptionData::from($purchase->user) : null,
            ),
            items: Lazy::whenLoaded(
                'items',
                $purchase,
                fn (): array => PurchaseItemData::collect($purchase->items)->all(),
            ),
        );
    }
}
