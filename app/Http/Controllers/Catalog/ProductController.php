<?php

namespace App\Http\Controllers\Catalog;

use App\Actions\Catalog\CreateProductAction;
use App\Actions\Catalog\DeleteProductAction;
use App\Actions\Catalog\SearchProductsAction;
use App\Actions\Catalog\UpdateProductAction;
use App\Data\Catalog\PriceChangeData;
use App\Data\Catalog\ProductData;
use App\Data\Sales\SaleProductOptionData;
use App\Data\Shared\EnumOptionData;
use App\Data\Shared\OptionData;
use App\Enums\ProductUnit;
use App\Http\Controllers\Controller;
use App\Http\Requests\Catalog\StoreProductRequest;
use App\Http\Requests\Catalog\UpdateProductRequest;
use App\Models\Catalog\Category;
use App\Models\Catalog\Product;
use App\Models\Suppliers\Supplier;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\LaravelData\PaginatedDataCollection;

class ProductController extends Controller
{
    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', Product::class);

        $search = trim((string) $request->input('search', ''));
        $hasStatusFilter = $request->filled('is_active')
            && in_array((string) $request->input('is_active'), ['0', '1', 'true', 'false'], true);

        $paginator = Product::query()
            ->with('category:id,name', 'supplier:id,name')
            ->when($search !== '', fn ($q) => $q->where(
                fn ($q) => $q->where('name', 'like', "%{$search}%")
                    ->orWhere('sku', 'like', "%{$search}%")
                    ->orWhere('barcode', 'like', "%{$search}%")
            ))
            ->when($request->filled('category_id'), fn ($q) => $q->where('category_id', $request->integer('category_id')))
            ->when($request->filled('supplier_id'), fn ($q) => $q->where('supplier_id', $request->integer('supplier_id')))
            ->when($hasStatusFilter, fn ($q) => $q->where('is_active', $request->boolean('is_active')))
            ->orderBy('name', 'asc')
            ->paginate(20)
            ->withQueryString();

        return Inertia::render('products/index', [
            'products' => ProductData::collect($paginator, PaginatedDataCollection::class),
            'categories' => OptionData::collect(
                Category::query()->orderBy('name', 'asc')->get(['id', 'name'])
            ),
            'suppliers' => OptionData::collect(
                Supplier::query()->orderBy('name', 'asc')->get(['id', 'name'])
            ),
            'filters' => $request->only('search', 'category_id', 'supplier_id', 'is_active'),
        ]);
    }

    public function search(Request $request, SearchProductsAction $searchProducts): JsonResponse
    {
        Gate::authorize('viewAny', Product::class);

        $ids = collect(explode(',', (string) $request->input('ids', '')))
            ->map(fn (string $id): string => trim($id))
            ->filter(fn (string $id): bool => ctype_digit($id))
            ->map(fn (string $id): int => (int) $id)
            ->unique()
            ->values()
            ->all();

        $products = $searchProducts->handle([
            'q' => (string) $request->input('q', ''),
            'branch_id' => $request->filled('branch_id') ? $request->integer('branch_id') : null,
            'supplier_id' => $request->filled('supplier_id') ? $request->integer('supplier_id') : null,
            'ids' => $ids,
        ]);

        return response()->json(SaleProductOptionData::collect($products));
    }

    public function create(): Response
    {
        Gate::authorize('create', Product::class);

        return Inertia::render('products/create', [
            'categories' => OptionData::collect(
                Category::query()->where('is_active', true)->orderBy('name', 'asc')->get(['id', 'name'])
            ),
            'suppliers' => OptionData::collect(
                Supplier::query()->where('is_active', true)->orderBy('name', 'asc')->get(['id', 'name'])
            ),
            'units' => EnumOptionData::fromCases(ProductUnit::cases()),
            'nextProductCount' => Product::withTrashed()->count() + 1,
        ]);
    }

    public function store(StoreProductRequest $request, CreateProductAction $createProduct): RedirectResponse
    {
        Gate::authorize('create', Product::class);

        $createProduct->handle($request->validated());

        return to_route('products.index')
            ->with('success', 'Producto creado correctamente.');
    }

    public function show(Product $product): Response
    {
        Gate::authorize('view', $product);

        $priceChanges = $product->priceChanges()
            ->with('user:id,name')
            ->latest('created_at')
            ->latest('id')
            ->limit(50)
            ->get();

        return Inertia::render('products/show', [
            'product' => ProductData::from($product->load('category:id,name', 'supplier:id,name')),
            'priceChanges' => PriceChangeData::collect($priceChanges),
        ]);
    }

    public function edit(Product $product): Response
    {
        Gate::authorize('update', $product);

        return Inertia::render('products/edit', [
            'product' => ProductData::from($product),
            'categories' => OptionData::collect(
                Category::query()->where('is_active', true)->orderBy('name', 'asc')->get(['id', 'name'])
            ),
            'suppliers' => OptionData::collect(
                Supplier::query()->where('is_active', true)->orderBy('name', 'asc')->get(['id', 'name'])
            ),
            'units' => EnumOptionData::fromCases(ProductUnit::cases()),
        ]);
    }

    public function update(UpdateProductRequest $request, Product $product, UpdateProductAction $updateProduct): RedirectResponse
    {
        Gate::authorize('update', $product);

        $updateProduct->handle($product, $request->validated(), $request->user()?->id);

        return to_route('products.index')
            ->with('success', 'Producto actualizado correctamente.');
    }

    public function destroy(Product $product, DeleteProductAction $deleteProduct): RedirectResponse
    {
        Gate::authorize('delete', $product);

        $deleteProduct->handle($product);

        return to_route('products.index')
            ->with('success', 'Producto eliminado correctamente.');
    }
}
