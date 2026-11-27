<?php

namespace App\Data\Inventory;

use App\Data\Shared\OptionData;
use App\Data\Shared\ProductOptionData;
use App\Enums\StockMovementType;
use App\Models\Inventory\StockMovement;
use Carbon\CarbonInterface;
use Spatie\LaravelData\Data;

class StockMovementData extends Data
{
    public function __construct(
        public int $id,
        public StockMovementType $type,
        public string $quantity,
        public float $previous_stock,
        public float $current_stock,
        public ?string $reason,
        public ?CarbonInterface $created_at,
        public ProductOptionData $product,
        public OptionData $branch,
        public OptionData $user,
    ) {}

    public static function fromModel(StockMovement $movement): self
    {
        return new self(
            id: $movement->id,
            type: $movement->type,
            quantity: (string) $movement->quantity,
            previous_stock: (float) $movement->previous_stock,
            current_stock: (float) $movement->current_stock,
            reason: $movement->reason,
            created_at: $movement->created_at,
            product: ProductOptionData::from($movement->product),
            branch: OptionData::from($movement->branch),
            user: OptionData::from($movement->user),
        );
    }
}
