<?php

namespace App\Http\Controllers\Inventory;

use App\Actions\Inventory\ApplyStockMovementAction;
use App\Data\Inventory\StockMovementData;
use App\Data\Shared\EnumOptionData;
use App\Data\Shared\OptionData;
use App\Data\Shared\ProductOptionData;
use App\Enums\StockMovementType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Inventory\StoreStockMovementRequest;
use App\Models\Branches\Branch;
use App\Models\Catalog\Product;
use App\Models\Inventory\StockMovement;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\LaravelData\PaginatedDataCollection;

class StockMovementController extends Controller
{
    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', StockMovement::class);

        $type = $this->textInput($request, 'type');
        $dateFrom = $this->textInput($request, 'date_from');
        $dateTo = $this->textInput($request, 'date_to');

        $paginator = StockMovement::query()
            ->with('product:id,name,sku', 'branch:id,name', 'user:id,name')
            ->when($type !== '', fn ($q) => $q->where('type', $type))
            ->when($request->filled('branch_id'), fn ($q) => $q->where('branch_id', $request->integer('branch_id')))
            ->when($dateFrom !== '', fn ($q) => $q->whereDate('created_at', '>=', $dateFrom))
            ->when($dateTo !== '', fn ($q) => $q->whereDate('created_at', '<=', $dateTo))
            ->latest('created_at')
            ->paginate(20)
            ->withQueryString();

        return Inertia::render('stock-movements/index', [
            'movements' => StockMovementData::collect($paginator, PaginatedDataCollection::class),
            'branches' => OptionData::collect(
                Branch::query()->where('is_active', true)->orderBy('name')->get(['id', 'name'])
            ),
            'types' => EnumOptionData::fromCases(StockMovementType::cases()),
            'filters' => $request->only('type', 'branch_id', 'date_from', 'date_to'),
        ]);
    }

    public function create(Request $request): Response
    {
        Gate::authorize('create', StockMovement::class);

        $branches = Branch::query()->where('is_active', true)->orderBy('name')->get(['id', 'name']);
        $userDefaultBranchId = $request->user()?->default_branch_id;
        $defaultBranchId = $userDefaultBranchId !== null && $branches->contains('id', $userDefaultBranchId)
            ? $userDefaultBranchId
            : null;

        return Inertia::render('stock-movements/create', [
            'branches' => OptionData::collect($branches),
            'defaultBranchId' => $defaultBranchId,
            'products' => ProductOptionData::collect(
                Product::query()->where('is_active', true)->orderBy('name')->get(['id', 'name', 'sku'])
            ),
            'types' => EnumOptionData::fromCases([
                StockMovementType::In,
                StockMovementType::Adjustment,
            ]),
        ]);
    }

    public function store(StoreStockMovementRequest $request, ApplyStockMovementAction $applyStockMovement): RedirectResponse
    {
        Gate::authorize('create', StockMovement::class);

        $applyStockMovement->handle($request->validated(), $request->user()?->id);

        return to_route('stock-movements.index')
            ->with('success', 'Movimiento de stock registrado correctamente.');
    }
}
