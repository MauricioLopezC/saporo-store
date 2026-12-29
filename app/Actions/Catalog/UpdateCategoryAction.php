<?php

namespace App\Actions\Catalog;

use App\Models\Catalog\Category;

/**
 * @phpstan-type UpdateCategoryInput array{
 *     name: string,
 *     description?: string|null,
 *     is_active?: bool|int|string,
 * }
 */
class UpdateCategoryAction
{
    /**
     * @param  UpdateCategoryInput  $data
     */
    public function handle(Category $category, array $data): Category
    {
        $category->update($data);

        return $category;
    }

    /**
     * @param  UpdateCategoryInput  $data
     */
    public function __invoke(Category $category, array $data): Category
    {
        return $this->handle($category, $data);
    }
}
