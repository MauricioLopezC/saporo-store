<?php

namespace App\Actions\Catalog;

use App\Models\Catalog\Category;

/**
 * @phpstan-type CreateCategoryInput array{
 *     name: string,
 *     description?: string|null,
 *     is_active?: bool|int|string,
 * }
 */
class CreateCategoryAction
{
    /**
     * @param  CreateCategoryInput  $data
     */
    public function handle(array $data): Category
    {
        return Category::create($data);
    }

    /**
     * @param  CreateCategoryInput  $data
     */
    public function __invoke(array $data): Category
    {
        return $this->handle($data);
    }
}
