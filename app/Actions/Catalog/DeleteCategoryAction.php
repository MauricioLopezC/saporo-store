<?php

namespace App\Actions\Catalog;

use App\Models\Catalog\Category;

class DeleteCategoryAction
{
    public function handle(Category $category): bool
    {
        return (bool) $category->delete();
    }

    public function __invoke(Category $category): bool
    {
        return $this->handle($category);
    }
}
