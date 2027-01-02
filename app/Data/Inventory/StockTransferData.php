<?php

namespace App\Data\Inventory;

use App\Data\Shared\OptionData;
use App\Models\Inventory\StockTransfer;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Spatie\LaravelData\Data;

class StockTransferData extends Data
{
    /**
     * @param  Collection<int, StockTransferItemData>|null  $items
     */
    public function __construct(
        public int $id,
        public string $transfer_number,
        public ?string $notes,
        public ?CarbonInterface $created_at,
        public OptionData $from_branch,
        public OptionData $to_branch,
        public OptionData $user,
        public int $items_count = 0,
        public ?Collection $items = null,
    ) {}

    public static function fromModel(StockTransfer $transfer): self
    {
        return new self(
            id: $transfer->id,
            transfer_number: $transfer->transfer_number,
            notes: $transfer->notes,
            created_at: $transfer->created_at,
            from_branch: OptionData::from($transfer->fromBranch),
            to_branch: OptionData::from($transfer->toBranch),
            user: OptionData::from($transfer->user),
            items_count: $transfer->items_count ?? ($transfer->relationLoaded('items') ? $transfer->items->count() : 0),
            items: $transfer->relationLoaded('items')
                ? $transfer->items->map(fn ($item) => StockTransferItemData::fromModel($item))
                : null,
        );
    }
}
