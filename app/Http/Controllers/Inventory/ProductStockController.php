<?php

namespace App\Http\Controllers\Inventory;

use App\Actions\Inventory\UpdateProductStockAction;
use App\Actions\Inventory\UpsertProductStockAction;
use App\Actions\Purchases\GetLowStockReplenishmentGroupsAction;
use App\Data\Inventory\ProductStockData;
use App\Data\Shared\OptionData;
use App\Data\Shared\ProductOptionData;
use App\Http\Controllers\Controller;
use App\Http\Requests\Inventory\StoreProductStockRequest;
use App\Http\Requests\Inventory\UpdateProductStockRequest;
use App\Models\Branches\Branch;
use App\Models\Catalog\Product;
use App\Models\Inventory\ProductStock;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\LaravelData\PaginatedDataCollection;

class ProductStockController extends Controller
{
    public function index(Request $request, GetLowStockReplenishmentGroupsAction $getLowStockGroups): Response
    {
        Gate::authorize('viewAny', ProductStock::class);

        $paginator = ProductStock::query()
            ->with('product:id,name,sku', 'branch:id,name')
            ->when($request->search, fn ($q) => $q->where(
                fn ($sub) => $sub->whereHas(
                    'product',
                    fn ($pq) => $pq->where('name', 'like', "%{$request->search}%")
                        ->orWhere('sku', 'like', "%{$request->search}%")
                )->orWhere('location', 'like', "%{$request->search}%")
            ))
            ->when($request->branch_id, fn ($q) => $q->where('branch_id', $request->branch_id))
            ->when($request->low_stock, fn ($q) => $q->whereColumn('stock', '<=', 'min_stock'))
            ->orderBy('branch_id')
            ->paginate(20)
            ->withQueryString();

        $branchFilter = $request->filled('branch_id') ? $request->integer('branch_id') : null;

        return Inertia::render('product-stock/index', [
            'stocks' => ProductStockData::collect($paginator, PaginatedDataCollection::class),
            'branches' => OptionData::collect(
                Branch::query()->where('is_active', true)->orderBy('name')->get(['id', 'name'])
            ),
            'filters' => $request->only('search', 'branch_id', 'low_stock'),
            'lowStockGroups' => $getLowStockGroups->handle($branchFilter),
        ]);
    }

    public function create(Request $request): Response
    {
        Gate::authorize('create', ProductStock::class);

        $branches = Branch::query()->where('is_active', true)->orderBy('name')->get(['id', 'name']);
        $userDefaultBranchId = $request->user()?->default_branch_id;
        $defaultBranchId = $userDefaultBranchId !== null && $branches->contains('id', $userDefaultBranchId)
            ? $userDefaultBranchId
            : null;

        return Inertia::render('product-stock/create', [
            'products' => ProductOptionData::collect(
                Product::query()->where('is_active', true)->orderBy('name')->get(['id', 'name', 'sku'])
            ),
            'branches' => OptionData::collect($branches),
            'defaultBranchId' => $defaultBranchId,
        ]);
    }

    public function store(StoreProductStockRequest $request, UpsertProductStockAction $upsertProductStock): RedirectResponse
    {
        Gate::authorize('create', ProductStock::class);

        $upsertProductStock->handle($request->validated());

        return to_route('product-stock.index')
            ->with('success', 'Stock registrado correctamente.');
    }

    public function edit(ProductStock $productStock): Response
    {
        Gate::authorize('update', $productStock);

        return Inertia::render('product-stock/edit', [
            'stock' => ProductStockData::from($productStock->load('product:id,name,sku', 'branch:id,name')),
        ]);
    }

    public function update(UpdateProductStockRequest $request, ProductStock $productStock, UpdateProductStockAction $updateProductStock): RedirectResponse
    {
        Gate::authorize('update', $productStock);

        $updateProductStock->handle($productStock, $request->validated());

        return to_route('product-stock.index')
            ->with('success', 'Stock actualizado correctamente.');
    }
}
