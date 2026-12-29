<?php

namespace App\Http\Controllers\Purchases;

use App\Actions\Purchases\CreatePurchaseAction;
use App\Actions\Purchases\DeletePurchaseAction;
use App\Actions\Purchases\GetLowStockReplenishmentGroupsAction;
use App\Actions\Purchases\MarkPurchaseAsOrderedAction;
use App\Actions\Purchases\ReceivePurchaseAction;
use App\Actions\Purchases\UpdatePurchaseAction;
use App\Data\Purchases\PurchaseData;
use App\Data\Purchases\PurchaseDraftItemData;
use App\Data\Shared\EnumOptionData;
use App\Data\Shared\OptionData;
use App\Enums\PurchaseStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Purchases\ReceivePurchaseRequest;
use App\Http\Requests\Purchases\StorePurchaseRequest;
use App\Http\Requests\Purchases\UpdatePurchaseRequest;
use App\Models\Branches\Branch;
use App\Models\Inventory\ProductStock;
use App\Models\Purchases\Purchase;
use App\Models\Suppliers\Supplier;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\LaravelData\PaginatedDataCollection;

class PurchaseController extends Controller
{
    public function index(Request $request, GetLowStockReplenishmentGroupsAction $getLowStockGroups): Response
    {
        Gate::authorize('viewAny', Purchase::class);

        $search = $this->textInput($request, 'search');

        $paginator = Purchase::query()
            ->with('branch:id,name', 'supplier:id,name', 'user:id,name')
            ->when($search !== '', fn ($q) => $q->where(
                fn ($sub) => $sub->where('purchase_number', 'like', "%{$search}%")
                    ->orWhere('invoice_number', 'like', "%{$search}%")
            ))
            ->when($request->filled('status'), fn ($q) => $q->where('status', $this->textInput($request, 'status')))
            ->when($request->filled('branch_id'), fn ($q) => $q->where('branch_id', $request->integer('branch_id')))
            ->when($request->filled('supplier_id'), fn ($q) => $q->where('supplier_id', $request->integer('supplier_id')))
            ->orderByDesc('created_at')
            ->paginate(20)
            ->withQueryString();

        return Inertia::render('purchases/index', [
            'purchases' => PurchaseData::collect($paginator, PaginatedDataCollection::class),
            'branches' => OptionData::collect(
                Branch::query()->where('is_active', true)->orderBy('name')->get(['id', 'name'])
            ),
            'suppliers' => OptionData::collect(
                Supplier::query()->where('is_active', true)->orderBy('name')->get(['id', 'name'])
            ),
            'statuses' => EnumOptionData::fromCases(PurchaseStatus::cases()),
            'filters' => $request->only('search', 'status', 'branch_id', 'supplier_id'),
            'lowStockGroups' => $getLowStockGroups->handle(),
        ]);
    }

    public function create(Request $request, GetLowStockReplenishmentGroupsAction $getLowStockGroups): Response
    {
        Gate::authorize('create', Purchase::class);

        $branches = Branch::query()->where('is_active', true)->orderBy('name')->get(['id', 'name']);
        $suppliers = Supplier::query()->where('is_active', true)->orderBy('name')->get(['id', 'name']);

        $requestedBranchId = $request->filled('branch_id') ? $request->integer('branch_id') : null;
        $requestedSupplierId = $request->filled('supplier_id') ? $request->integer('supplier_id') : null;
        $requestedProductId = $request->filled('product_id') ? $request->integer('product_id') : null;
        $fromLowStock = $request->boolean('from_low_stock');

        $userDefaultBranchId = $request->user()?->default_branch_id;
        $defaultBranchId = $requestedBranchId !== null && $branches->contains('id', $requestedBranchId)
            ? $requestedBranchId
            : ($userDefaultBranchId !== null && $branches->contains('id', $userDefaultBranchId)
                ? $userDefaultBranchId
                : null);

        $defaultSupplierId = $requestedSupplierId !== null && $suppliers->contains('id', $requestedSupplierId)
            ? $requestedSupplierId
            : null;

        $prefilledItems = [];

        if ($fromLowStock) {
            $lowStockRows = ProductStock::query()
                ->with('product:id,name,sku,cost,supplier_id,is_active')
                ->whereColumn('stock', '<=', 'min_stock')
                ->whereHas('product', function ($q) use ($defaultSupplierId, $requestedProductId): void {
                    $q->where('is_active', true)
                        ->when($defaultSupplierId !== null, fn ($pq) => $pq->where('supplier_id', $defaultSupplierId))
                        ->when($requestedProductId !== null, fn ($pq) => $pq->where('id', $requestedProductId));
                })
                ->when($defaultBranchId !== null, fn ($q) => $q->where('branch_id', $defaultBranchId))
                ->orderByRaw('(stock - min_stock) ASC')
                ->get();

            if ($defaultSupplierId === null && $lowStockRows->isNotEmpty()) {
                $firstSupplierId = $lowStockRows->first()->product?->supplier_id;
                if ($firstSupplierId !== null && $suppliers->contains('id', $firstSupplierId)) {
                    $defaultSupplierId = $firstSupplierId;
                }
            }

            $prefilledItems = $lowStockRows
                ->unique('product_id')
                ->map(function (ProductStock $row): ?PurchaseDraftItemData {
                    if ($row->product === null) {
                        return null;
                    }

                    $deficit = max(1, (float) ceil(max((float) $row->min_stock * 2 - (float) $row->stock, (float) $row->min_stock - (float) $row->stock)));

                    return new PurchaseDraftItemData(
                        product_id: $row->product_id,
                        sku: $row->product->sku,
                        name: $row->product->name,
                        quantity: $deficit,
                        unit_cost: (string) $row->product->cost,
                        current_stock: (float) $row->stock,
                        min_stock: (float) $row->min_stock,
                    );
                })
                ->whereNotNull()
                ->values()
                ->all();
        }

        return Inertia::render('purchases/create', [
            'branches' => OptionData::collect($branches),
            'suppliers' => OptionData::collect($suppliers),
            'defaultBranchId' => $defaultBranchId,
            'defaultSupplierId' => $defaultSupplierId,
            'prefilledItems' => $prefilledItems,
            'fromLowStock' => $fromLowStock,
            'lowStockGroups' => $getLowStockGroups->handle(),
        ]);
    }

    public function store(StorePurchaseRequest $request, CreatePurchaseAction $createPurchase): RedirectResponse
    {
        Gate::authorize('create', Purchase::class);

        $purchase = $createPurchase->handle($request->validated(), $request->user()?->id);

        return to_route('purchases.show', $purchase)
            ->with('success', "Compra {$purchase->purchase_number} registrada correctamente.");
    }

    public function show(Purchase $purchase): Response
    {
        Gate::authorize('view', $purchase);

        $purchase->load('branch:id,name', 'supplier:id,name', 'user:id,name', 'items.product:id,name,sku');

        return Inertia::render('purchases/show', [
            'purchase' => PurchaseData::from($purchase),
        ]);
    }

    public function edit(Purchase $purchase): Response|RedirectResponse
    {
        Gate::authorize('update', $purchase);

        if (! $purchase->status->isEditable()) {
            return to_route('purchases.show', $purchase)
                ->with('error', 'No se puede editar una compra recibida o cancelada.');
        }

        $purchase->load('branch:id,name', 'supplier:id,name', 'items.product:id,name,sku');

        return Inertia::render('purchases/edit', [
            'purchase' => PurchaseData::from($purchase),
            'branches' => OptionData::collect(
                Branch::query()->where('is_active', true)->orderBy('name')->get(['id', 'name'])
            ),
            'suppliers' => OptionData::collect(
                Supplier::query()->where('is_active', true)->orderBy('name')->get(['id', 'name'])
            ),
            'statuses' => EnumOptionData::fromCases([
                PurchaseStatus::Draft,
                PurchaseStatus::Ordered,
                PurchaseStatus::Cancelled,
            ]),
        ]);
    }

    public function update(UpdatePurchaseRequest $request, Purchase $purchase, UpdatePurchaseAction $updatePurchase): RedirectResponse
    {
        Gate::authorize('update', $purchase);

        $updatePurchase->handle($purchase, $request->validated());

        return to_route('purchases.show', $purchase)
            ->with('success', 'Compra actualizada correctamente.');
    }

    public function order(Purchase $purchase, MarkPurchaseAsOrderedAction $markAsOrdered): RedirectResponse
    {
        Gate::authorize('order', $purchase);

        $markAsOrdered->handle($purchase);

        return to_route('purchases.show', $purchase)
            ->with('success', "Compra {$purchase->purchase_number} marcada como ordenada.");
    }

    public function receive(ReceivePurchaseRequest $request, Purchase $purchase, ReceivePurchaseAction $receivePurchase): RedirectResponse
    {
        Gate::authorize('receive', $purchase);

        $receivePurchase->handle($purchase, $request->validated(), $request->user()?->id);

        return to_route('purchases.show', $purchase)
            ->with('success', "Mercadería de {$purchase->purchase_number} recibida y sumada al stock.");
    }

    public function destroy(Purchase $purchase, DeletePurchaseAction $deletePurchase): RedirectResponse
    {
        Gate::authorize('delete', $purchase);

        $purchaseNumber = $purchase->purchase_number;
        $deletePurchase->handle($purchase);

        return to_route('purchases.index')
            ->with('success', "Compra {$purchaseNumber} eliminada correctamente.");
    }
}
