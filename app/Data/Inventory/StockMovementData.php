<?php

namespace App\Data\Inventory;

use App\Data\Shared\OptionData;
use App\Data\Shared\ProductOptionData;
use App\Enums\StockMovementReason;
use App\Enums\StockMovementType;
use App\Models\Inventory\StockMovement;
use App\Models\Inventory\StockTransfer;
use App\Models\Purchases\Purchase;
use App\Models\Sales\Sale;
use Carbon\CarbonInterface;
use Spatie\LaravelData\Data;

class StockMovementData extends Data
{
    public function __construct(
        public int $id,
        public StockMovementType $type,
        public string $quantity,
        public float $delta,
        public float $previous_stock,
        public float $current_stock,
        public ?string $reason,
        public ?StockMovementReason $reason_code,
        public ?string $reason_code_label,
        public ?string $reference_type,
        public ?int $reference_id,
        public ?string $reference_label,
        public ?string $reference_url,
        public ?CarbonInterface $created_at,
        public ProductOptionData $product,
        public OptionData $branch,
        public OptionData $user,
    ) {}

    public static function fromModel(StockMovement $movement): self
    {
        [$referenceLabel, $referenceUrl] = self::resolveReference($movement);

        return new self(
            id: $movement->id,
            type: $movement->type,
            quantity: (string) $movement->quantity,
            delta: (float) $movement->delta,
            previous_stock: (float) $movement->previous_stock,
            current_stock: (float) $movement->current_stock,
            reason: $movement->reason,
            reason_code: $movement->reason_code,
            reason_code_label: $movement->reason_code?->label(),
            reference_type: $movement->reference_type,
            reference_id: $movement->reference_id,
            reference_label: $referenceLabel,
            reference_url: $referenceUrl,
            created_at: $movement->created_at,
            product: ProductOptionData::from($movement->product),
            branch: OptionData::from($movement->branch),
            user: OptionData::from($movement->user),
        );
    }

    /**
     * @return array{0: ?string, 1: ?string}
     */
    private static function resolveReference(StockMovement $movement): array
    {
        if (! $movement->relationLoaded('reference') || $movement->reference === null) {
            return [null, null];
        }

        $reference = $movement->reference;

        if ($reference instanceof Sale) {
            return [$reference->sale_number, route('sales.show', $reference->id)];
        }

        if ($reference instanceof Purchase) {
            return [$reference->purchase_number, route('purchases.show', $reference->id)];
        }

        if ($reference instanceof StockTransfer) {
            return [$reference->transfer_number, route('stock-transfers.show', $reference->id)];
        }

        return [null, null];
    }
}
