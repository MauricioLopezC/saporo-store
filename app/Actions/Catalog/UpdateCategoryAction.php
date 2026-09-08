<?php

namespace App\Actions\Catalog;

use App\Models\Catalog\Category;

class UpdateCategoryAction
{
    /**
     * @param array{
     *     name: string,
     *     description?: string|null,
     *     is_active?: bool,
     * } $data
     */
    public function handle(Category $category, array $data): Category
    {
        $category->update($data);

        return $category;
    }

    /**
     * @param array{
     *     name: string,
     *     description?: string|null,
     *     is_active?: bool,
     * } $data
     */
    public function __invoke(Category $category, array $data): Category
    {
        return $this->handle($category, $data);
    }
}
