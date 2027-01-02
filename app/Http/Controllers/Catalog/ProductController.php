<?php

namespace App\Http\Controllers\Catalog;

use App\Actions\Catalog\CreateProductAction;
use App\Actions\Catalog\DeleteProductAction;
use App\Actions\Catalog\SearchProductsAction;
use App\Actions\Catalog\UpdateProductAction;
use App\Data\Catalog\PriceChangeData;
use App\Data\Catalog\ProductData;
use App\Data\Inventory\StockMovementData;
use App\Data\Sales\SaleProductOptionData;
use App\Data\Shared\EnumOptionData;
use App\Data\Shared\OptionData;
use App\Enums\ProductUnit;
use App\Enums\StockMovementType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Catalog\StoreProductRequest;
use App\Http\Requests\Catalog\UpdateProductRequest;
use App\Models\Branches\Branch;
use App\Models\Catalog\Category;
use App\Models\Catalog\Product;
use App\Models\Inventory\ProductStock;
use App\Models\Inventory\StockMovement;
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

        $search = $this->textInput($request, 'search');
        $hasStatusFilter = in_array($this->textInput($request, 'is_active'), ['0', '1', 'true', 'false'], true);

        $paginator = Product::query()
            ->with('category:id,name', 'supplier:id,name')
            ->when($search !== '', fn ($q) => $q->where(
                fn ($q) => $q->whereLike('name', "%{$search}%")
                    ->orWhereLike('sku', "%{$search}%")
                    ->orWhereLike('barcode', "%{$search}%")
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

        $ids = collect(explode(',', $this->textInput($request, 'ids')))
            ->map(fn (string $id): string => trim($id))
            ->filter(fn (string $id): bool => ctype_digit($id))
            ->map(fn (string $id): int => (int) $id)
            ->unique()
            ->values()
            ->all();

        $products = $searchProducts->handle([
            'q' => $this->textInput($request, 'q'),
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

    public function show(Request $request, Product $product): Response
    {
        Gate::authorize('view', $product);

        $priceChanges = $product->priceChanges()
            ->with('user:id,name')
            ->latest('created_at')
            ->latest('id')
            ->limit(50)
            ->get();

        $stocks = ProductStock::query()
            ->where('product_id', $product->id)
            ->with('branch:id,name')
            ->get()
            ->sortBy(fn (ProductStock $stock): string => $stock->branch !== null ? $stock->branch->name : '')
            ->values()
            ->map(fn (ProductStock $stock): array => [
                'id' => $stock->id,
                'branch' => OptionData::from($stock->branch),
                'stock' => (float) $stock->stock,
                'min_stock' => (float) $stock->min_stock,
                'location' => $stock->location,
                'is_low_stock' => (float) $stock->stock <= (float) $stock->min_stock,
            ]);

        $type = $this->textInput($request, 'type');
        $dateFrom = $this->textInput($request, 'date_from');
        $dateTo = $this->textInput($request, 'date_to');

        $kardexQuery = StockMovement::query()
            ->where('product_id', $product->id)
            ->when($request->filled('branch_id'), fn ($q) => $q->where('branch_id', $request->integer('branch_id')))
            ->when($type !== '', fn ($q) => $q->where('type', $type))
            ->when($dateFrom !== '', fn ($q) => $q->whereDate('created_at', '>=', $dateFrom))
            ->when($dateTo !== '', fn ($q) => $q->whereDate('created_at', '<=', $dateTo));

        /** @var object{total_in: numeric-string|int|float|null, total_out: numeric-string|int|float|null}|null $totals */
        $totals = (clone $kardexQuery)
            ->toBase()
            ->selectRaw('COALESCE(SUM(CASE WHEN delta > 0 THEN delta ELSE 0 END), 0) as total_in')
            ->selectRaw('COALESCE(SUM(CASE WHEN delta < 0 THEN ABS(delta) ELSE 0 END), 0) as total_out')
            ->first();

        $totalIn = $totals !== null && is_numeric($totals->total_in) ? round((float) $totals->total_in, 3) : 0.0;
        $totalOut = $totals !== null && is_numeric($totals->total_out) ? round((float) $totals->total_out, 3) : 0.0;

        $kardexPaginator = $kardexQuery
            ->with(['product:id,name,sku', 'branch:id,name', 'user:id,name', 'reference'])
            ->latest('created_at')
            ->latest('id')
            ->paginate(20, ['*'], 'kardex_page')
            ->withQueryString();

        return Inertia::render('products/show', [
            'product' => ProductData::from($product->load('category:id,name', 'supplier:id,name')),
            'priceChanges' => PriceChangeData::collect($priceChanges),
            'stocks' => $stocks,
            'kardex' => StockMovementData::collect($kardexPaginator, PaginatedDataCollection::class),
            'kardexSummary' => [
                'total_in' => $totalIn,
                'total_out' => $totalOut,
                'net_change' => round($totalIn - $totalOut, 3),
            ],
            'branches' => OptionData::collect(
                Branch::query()->where('is_active', true)->orderBy('name')->get(['id', 'name'])
            ),
            'movementTypes' => EnumOptionData::fromCases(StockMovementType::cases()),
            'kardexFilters' => $request->only('branch_id', 'type', 'date_from', 'date_to'),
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
