<?php

namespace App\Actions\Catalog;

use App\Models\Catalog\Category;

class CreateCategoryAction
{
    /**
     * @param array{
     *     name: string,
     *     description?: string|null,
     *     is_active?: bool,
     * } $data
     */
    public function handle(array $data): Category
    {
        return Category::create($data);
    }

    /**
     * @param array{
     *     name: string,
     *     description?: string|null,
     *     is_active?: bool,
     * } $data
     */
    public function __invoke(array $data): Category
    {
        return $this->handle($data);
    }
}
