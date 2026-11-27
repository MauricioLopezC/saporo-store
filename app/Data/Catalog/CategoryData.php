<?php

namespace App\Data\Catalog;

use App\Models\Catalog\Category;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Optional;

class CategoryData extends Data
{
    public function __construct(
        public int $id,
        public string $name,
        public ?string $description,
        public bool $is_active,
        public int|Optional $products_count,
    ) {}

    public static function fromModel(Category $category): self
    {
        return new self(
            id: $category->id,
            name: $category->name,
            description: $category->description,
            is_active: (bool) $category->is_active,
            products_count: isset($category->products_count)
                ? (int) $category->products_count
                : Optional::create(),
        );
    }
}
