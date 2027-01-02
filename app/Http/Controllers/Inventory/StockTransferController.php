<?php

namespace App\Http\Controllers\Inventory;

use App\Actions\Inventory\CreateStockTransferAction;
use App\Data\Inventory\StockTransferData;
use App\Data\Shared\OptionData;
use App\Data\Shared\ProductOptionData;
use App\Http\Controllers\Controller;
use App\Http\Requests\Inventory\StoreStockTransferRequest;
use App\Models\Branches\Branch;
use App\Models\Catalog\Product;
use App\Models\Inventory\StockTransfer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\LaravelData\PaginatedDataCollection;

class StockTransferController extends Controller
{
    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', StockTransfer::class);

        $search = $this->textInput($request, 'search');

        $paginator = StockTransfer::query()
            ->with('fromBranch:id,name', 'toBranch:id,name', 'user:id,name')
            ->withCount('items')
            ->when($search !== '', fn ($q) => $q->where('transfer_number', 'like', "%{$search}%"))
            ->when($request->filled('from_branch_id'), fn ($q) => $q->where('from_branch_id', $request->integer('from_branch_id')))
            ->when($request->filled('to_branch_id'), fn ($q) => $q->where('to_branch_id', $request->integer('to_branch_id')))
            ->latest('created_at')
            ->paginate(20)
            ->withQueryString();

        return Inertia::render('stock-transfers/index', [
            'transfers' => StockTransferData::collect($paginator, PaginatedDataCollection::class),
            'branches' => OptionData::collect(
                Branch::query()->where('is_active', true)->orderBy('name')->get(['id', 'name'])
            ),
            'filters' => $request->only('search', 'from_branch_id', 'to_branch_id'),
        ]);
    }

    public function create(Request $request): Response
    {
        Gate::authorize('create', StockTransfer::class);

        $branches = Branch::query()->where('is_active', true)->orderBy('name')->get(['id', 'name']);
        $userDefaultBranchId = $request->user()?->default_branch_id;
        $defaultFromBranchId = $userDefaultBranchId !== null && $branches->contains('id', $userDefaultBranchId)
            ? $userDefaultBranchId
            : null;

        return Inertia::render('stock-transfers/create', [
            'branches' => OptionData::collect($branches),
            'defaultFromBranchId' => $defaultFromBranchId,
            'products' => ProductOptionData::collect(
                Product::query()->where('is_active', true)->orderBy('name')->get(['id', 'name', 'sku'])
            ),
        ]);
    }

    public function store(StoreStockTransferRequest $request, CreateStockTransferAction $createStockTransfer): RedirectResponse
    {
        Gate::authorize('create', StockTransfer::class);

        $transfer = $createStockTransfer->handle($request->validated(), $request->user()?->id);

        return to_route('stock-transfers.show', $transfer)
            ->with('success', "Transferencia {$transfer->transfer_number} registrada correctamente.");
    }

    public function show(StockTransfer $stockTransfer): Response
    {
        Gate::authorize('view', $stockTransfer);

        $stockTransfer->load([
            'fromBranch:id,name',
            'toBranch:id,name',
            'user:id,name',
            'items.product:id,name,sku',
        ]);

        return Inertia::render('stock-transfers/show', [
            'transfer' => StockTransferData::from($stockTransfer),
        ]);
    }
}
