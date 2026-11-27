<?php

namespace App\Data\Branches;

use App\Models\Branches\Branch;
use Carbon\CarbonInterface;
use Spatie\LaravelData\Data;

class BranchData extends Data
{
    public function __construct(
        public int $id,
        public string $name,
        public ?string $sale_prefix,
        public string $address,
        public ?string $phone,
        public bool $is_active,
        public ?CarbonInterface $created_at,
    ) {}

    public static function fromModel(Branch $branch): self
    {
        return new self(
            id: $branch->id,
            name: $branch->name,
            sale_prefix: $branch->sale_prefix,
            address: $branch->address,
            phone: $branch->phone,
            is_active: (bool) $branch->is_active,
            created_at: $branch->created_at,
        );
    }
}
