<?php

namespace App\Http\Controllers\Sales;

use App\Actions\Sales\CreateSaleAction;
use App\Actions\Sales\DeleteSaleAction;
use App\Actions\Sales\UpdateSaleAction;
use App\Data\Branches\BranchData;
use App\Data\Sales\SaleData;
use App\Data\Shared\EnumOptionData;
use App\Data\Shared\OptionData;
use App\Enums\PaymentMethod;
use App\Enums\SaleStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Sales\StoreSaleRequest;
use App\Http\Requests\Sales\UpdateSaleRequest;
use App\Models\Branches\Branch;
use App\Models\CashRegister\CashRegister;
use App\Models\Sales\Sale;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\LaravelData\PaginatedDataCollection;

class SaleController extends Controller
{
    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', Sale::class);

        $status = $this->textInput($request, 'status');

        $paginator = Sale::query()
            ->with('branch:id,name', 'customer:id,name', 'user:id,name', 'payments')
            ->when($status !== '', fn ($q) => $q->where('status', $status))
            ->when($request->filled('branch_id'), fn ($q) => $q->where('branch_id', $request->integer('branch_id')))
            ->orderByDesc('created_at')
            ->paginate(20)
            ->withQueryString();

        return Inertia::render('sales/index', [
            'sales' => SaleData::collect($paginator, PaginatedDataCollection::class),
            'branches' => OptionData::collect(
                Branch::query()->where('is_active', true)->orderBy('name')->get(['id', 'name'])
            ),
            'filters' => $request->only('status', 'branch_id'),
            'statuses' => EnumOptionData::fromCases(SaleStatus::cases()),
        ]);
    }

    public function create(Request $request): Response
    {
        Gate::authorize('create', Sale::class);

        $branches = Branch::query()->where('is_active', true)->orderBy('name')->get(['id', 'name']);
        $userDefaultBranchId = $request->user()?->default_branch_id;
        $defaultBranchId = $userDefaultBranchId !== null && $branches->contains('id', $userDefaultBranchId)
            ? $userDefaultBranchId
            : null;

        return Inertia::render('sales/create', [
            'branches' => OptionData::collect($branches),
            'defaultBranchId' => $defaultBranchId,
            'paymentMethods' => EnumOptionData::fromCases(PaymentMethod::cases()),
            'openCashRegisterBranchIds' => CashRegister::query()
                ->open()
                ->pluck('branch_id')
                ->values()
                ->all(),
        ]);
    }

    public function store(StoreSaleRequest $request, CreateSaleAction $createSale): RedirectResponse
    {
        Gate::authorize('create', Sale::class);

        $sale = $createSale->handle($request->validated(), $request->user()?->id);

        return to_route('sales.show', $sale)
            ->with('success', "Venta {$sale->sale_number} registrada correctamente.");
    }

    public function show(Sale $sale): Response
    {
        Gate::authorize('view', $sale);

        $sale->load('branch', 'customer:id,name', 'user:id,name', 'items.product:id,name,sku', 'payments');

        return Inertia::render('sales/show', [
            'sale' => SaleData::from($sale),
            'branch' => $sale->branch ? BranchData::from($sale->branch) : null,
        ]);
    }

    public function edit(Sale $sale): Response
    {
        Gate::authorize('update', $sale);

        return Inertia::render('sales/edit', [
            'sale' => SaleData::from($sale->load('items.product:id,name,sku', 'payments')),
            'statuses' => EnumOptionData::fromCases(SaleStatus::cases()),
            'paymentMethods' => EnumOptionData::fromCases(PaymentMethod::cases()),
            'hasOpenCashRegister' => CashRegister::query()
                ->open()
                ->forBranch($sale->branch_id)
                ->exists(),
        ]);
    }

    public function update(UpdateSaleRequest $request, Sale $sale, UpdateSaleAction $updateSale): RedirectResponse
    {
        Gate::authorize('update', $sale);

        $updateSale->handle($sale, $request->validated(), $request->user()?->id);

        return to_route('sales.show', $sale)
            ->with('success', 'Venta actualizada correctamente.');
    }

    public function destroy(Request $request, Sale $sale, DeleteSaleAction $deleteSale): RedirectResponse
    {
        Gate::authorize('delete', $sale);

        $deleteSale->handle($sale, $request->user()?->id);

        return to_route('sales.index')
            ->with('success', "Venta {$sale->sale_number} eliminada correctamente.");
    }
}
