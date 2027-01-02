<?php

namespace App\Http\Controllers\Inventory;

use App\Actions\Inventory\ApplyStockMovementAction;
use App\Data\Inventory\StockMovementData;
use App\Data\Shared\EnumOptionData;
use App\Data\Shared\OptionData;
use App\Data\Shared\ProductOptionData;
use App\Enums\StockMovementReason;
use App\Enums\StockMovementType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Inventory\StoreStockMovementRequest;
use App\Models\Branches\Branch;
use App\Models\Catalog\Product;
use App\Models\Inventory\StockMovement;
use App\Models\Users\User;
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

        $search = $this->textInput($request, 'search');
        $type = $this->textInput($request, 'type');
        $dateFrom = $this->textInput($request, 'date_from');
        $dateTo = $this->textInput($request, 'date_to');

        $paginator = StockMovement::query()
            ->with(['product:id,name,sku', 'branch:id,name', 'user:id,name', 'reference'])
            ->when($search !== '', fn ($q) => $q->whereHas('product', fn ($pq) => $pq->withTrashed()->where(
                fn ($inner) => $inner->whereLike('name', "%{$search}%")
                    ->orWhereLike('sku', "%{$search}%")
                    ->orWhereLike('barcode', "%{$search}%")
            )))
            ->when($request->filled('product_id'), fn ($q) => $q->where('product_id', $request->integer('product_id')))
            ->when($request->filled('user_id'), fn ($q) => $q->where('user_id', $request->integer('user_id')))
            ->when($type !== '', fn ($q) => $q->where('type', $type))
            ->when($request->filled('branch_id'), fn ($q) => $q->where('branch_id', $request->integer('branch_id')))
            ->when($dateFrom !== '', fn ($q) => $q->whereDate('created_at', '>=', $dateFrom))
            ->when($dateTo !== '', fn ($q) => $q->whereDate('created_at', '<=', $dateTo))
            ->latest('created_at')
            ->latest('id')
            ->paginate(20)
            ->withQueryString();

        return Inertia::render('stock-movements/index', [
            'movements' => StockMovementData::collect($paginator, PaginatedDataCollection::class),
            'branches' => OptionData::collect(
                Branch::query()->where('is_active', true)->orderBy('name')->get(['id', 'name'])
            ),
            'users' => OptionData::collect(
                User::query()->orderBy('name')->get(['id', 'name'])
            ),
            'types' => EnumOptionData::fromCases(StockMovementType::cases()),
            'filters' => $request->only('search', 'product_id', 'user_id', 'type', 'branch_id', 'date_from', 'date_to'),
        ]);
    }

    public function create(Request $request): Response
    {
        Gate::authorize('create', StockMovement::class);

        $branches = Branch::query()->where('is_active', true)->orderBy('name')->get(['id', 'name']);
        $userDefaultBranchId = $request->user()?->default_branch_id;
        $requestedBranchId = $request->filled('branch_id') ? $request->integer('branch_id') : null;
        $defaultBranchId = $requestedBranchId !== null && $branches->contains('id', $requestedBranchId)
            ? $requestedBranchId
            : ($userDefaultBranchId !== null && $branches->contains('id', $userDefaultBranchId)
                ? $userDefaultBranchId
                : null);

        $requestedProductId = $request->filled('product_id') ? $request->integer('product_id') : null;

        $allowedTypes = [
            StockMovementType::In,
            StockMovementType::Out,
        ];

        if ($request->user()?->can('adjust', StockMovement::class)) {
            $allowedTypes[] = StockMovementType::Adjustment;
        }

        $reasonsByType = [];
        foreach ($allowedTypes as $type) {
            $reasonsByType[$type->value] = EnumOptionData::fromCases(
                StockMovementReason::forMovementType($type)
            );
        }

        return Inertia::render('stock-movements/create', [
            'branches' => OptionData::collect($branches),
            'defaultBranchId' => $defaultBranchId,
            'defaultProductId' => $requestedProductId,
            'products' => ProductOptionData::collect(
                Product::query()->where('is_active', true)->orderBy('name')->get(['id', 'name', 'sku'])
            ),
            'types' => EnumOptionData::fromCases($allowedTypes),
            'reasonsByType' => $reasonsByType,
        ]);
    }

    public function store(StoreStockMovementRequest $request, ApplyStockMovementAction $applyStockMovement): RedirectResponse
    {
        Gate::authorize('create', StockMovement::class);

        $validated = $request->validated();
        $rawReasonCode = $validated['reason_code'] ?? null;
        $reasonCode = $rawReasonCode instanceof StockMovementReason
            ? $rawReasonCode
            : (is_string($rawReasonCode) ? StockMovementReason::tryFrom($rawReasonCode) : null);

        if (! isset($validated['reason']) || trim((string) $validated['reason']) === '') {
            $validated['reason'] = $reasonCode?->label() ?? 'Movimiento manual';
        }

        $applyStockMovement->handle($validated, $request->user()?->id);

        return to_route('stock-movements.index')
            ->with('success', 'Movimiento de stock registrado correctamente.');
    }
}
