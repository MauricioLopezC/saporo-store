<?php

namespace App\Data\Catalog;

use App\Data\Shared\OptionData;
use App\Models\Catalog\PriceChange;
use Carbon\CarbonInterface;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Lazy;

class PriceChangeData extends Data
{
    public function __construct(
        public int $id,
        public int $product_id,
        public ?int $user_id,
        public string $previous_price,
        public string $new_price,
        public ?string $previous_cost,
        public ?string $new_cost,
        public ?string $percentage,
        public ?string $reason,
        public ?string $batch_id,
        public ?CarbonInterface $created_at,
        public Lazy|OptionData|null $user,
    ) {}

    public static function fromModel(PriceChange $priceChange): self
    {
        $canViewCost = ! auth()->check() || auth()->user()->isAdmin();

        return new self(
            id: $priceChange->id,
            product_id: $priceChange->product_id,
            user_id: $priceChange->user_id,
            previous_price: (string) $priceChange->previous_price,
            new_price: (string) $priceChange->new_price,
            previous_cost: $canViewCost && $priceChange->previous_cost !== null ? (string) $priceChange->previous_cost : null,
            new_cost: $canViewCost && $priceChange->new_cost !== null ? (string) $priceChange->new_cost : null,
            percentage: $priceChange->percentage !== null ? (string) $priceChange->percentage : null,
            reason: $priceChange->reason,
            batch_id: $priceChange->batch_id,
            created_at: $priceChange->created_at,
            user: Lazy::whenLoaded(
                'user',
                $priceChange,
                fn (): ?OptionData => $priceChange->user ? OptionData::from($priceChange->user) : null,
            ),
        );
    }
}
