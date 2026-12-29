<?php

namespace App\Http\Controllers\Catalog;

use App\Actions\Catalog\CreateCategoryAction;
use App\Actions\Catalog\DeleteCategoryAction;
use App\Actions\Catalog\UpdateCategoryAction;
use App\Data\Catalog\CategoryData;
use App\Http\Controllers\Controller;
use App\Http\Requests\Catalog\StoreCategoryRequest;
use App\Http\Requests\Catalog\UpdateCategoryRequest;
use App\Models\Catalog\Category;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\LaravelData\PaginatedDataCollection;

class CategoryController extends Controller
{
    public function index(): Response
    {
        Gate::authorize('viewAny', Category::class);

        $paginator = Category::query()
            ->withCount('products')
            ->orderBy('name')
            ->paginate(20)
            ->withQueryString();

        return Inertia::render('categories/index', [
            'categories' => CategoryData::collect($paginator, PaginatedDataCollection::class),
        ]);
    }

    public function create(): Response
    {
        Gate::authorize('create', Category::class);

        return Inertia::render('categories/create');
    }

    public function store(StoreCategoryRequest $request, CreateCategoryAction $createCategory): RedirectResponse
    {
        Gate::authorize('create', Category::class);

        $createCategory->handle($request->validated());

        return to_route('categories.index')
            ->with('success', 'Categoría creada correctamente.');
    }

    public function edit(Category $category): Response
    {
        Gate::authorize('update', $category);

        return Inertia::render('categories/edit', [
            'category' => CategoryData::from($category),
        ]);
    }

    public function update(UpdateCategoryRequest $request, Category $category, UpdateCategoryAction $updateCategory): RedirectResponse
    {
        Gate::authorize('update', $category);

        $updateCategory->handle($category, $request->validated());

        return to_route('categories.index')
            ->with('success', 'Categoría actualizada correctamente.');
    }

    public function destroy(Category $category, DeleteCategoryAction $deleteCategory): RedirectResponse
    {
        Gate::authorize('delete', $category);

        $deleteCategory->handle($category);

        return to_route('categories.index')
            ->with('success', 'Categoría eliminada correctamente.');
    }
}
