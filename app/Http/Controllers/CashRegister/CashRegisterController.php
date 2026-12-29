<?php

namespace App\Http\Controllers\CashRegister;

use App\Actions\CashRegister\CalculateCashRegisterSummaryAction;
use App\Actions\CashRegister\CloseCashRegisterAction;
use App\Actions\CashRegister\OpenCashRegisterAction;
use App\Actions\CashRegister\RecordCashMovementAction;
use App\Data\CashRegister\CashRegisterData;
use App\Data\Shared\EnumOptionData;
use App\Data\Shared\OptionData;
use App\Enums\CashMovementType;
use App\Enums\PaymentMethod;
use App\Http\Controllers\Controller;
use App\Http\Requests\CashRegister\CloseCashRegisterRequest;
use App\Http\Requests\CashRegister\OpenCashRegisterRequest;
use App\Http\Requests\CashRegister\StoreCashMovementRequest;
use App\Models\Branches\Branch;
use App\Models\CashRegister\CashRegister;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\LaravelData\PaginatedDataCollection;

class CashRegisterController extends Controller
{
    public function index(Request $request, CalculateCashRegisterSummaryAction $calculateSummary): Response
    {
        Gate::authorize('viewAny', CashRegister::class);

        $branches = Branch::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name']);

        $userDefaultBranchId = $request->user()?->default_branch_id;
        $defaultBranchId = $userDefaultBranchId !== null && $branches->contains('id', $userDefaultBranchId)
            ? $userDefaultBranchId
            : $branches->first()?->id;

        $selectedBranchId = $request->filled('branch_id')
            ? (int) $request->input('branch_id')
            : $defaultBranchId;

        $activeRegister = null;

        if ($selectedBranchId !== null) {
            $openRegister = CashRegister::query()
                ->open()
                ->forBranch($selectedBranchId)
                ->with(['branch:id,name', 'openedBy:id,name', 'movements.user:id,name', 'movements.sale:id,sale_number'])
                ->first();

            if ($openRegister) {
                $summary = $calculateSummary->handle($openRegister);
                $activeRegister = CashRegisterData::fromModel($openRegister, $summary);
            }
        }

        $closedPaginator = CashRegister::query()
            ->closed()
            ->with(['branch:id,name', 'openedBy:id,name', 'closedBy:id,name'])
            ->when($request->filled('branch_id'), fn ($q) => $q->where('branch_id', (int) $request->input('branch_id')))
            ->orderByDesc('closed_at')
            ->paginate(15)
            ->withQueryString();

        return Inertia::render('cash-registers/index', [
            'branches' => OptionData::collect($branches),
            'selectedBranchId' => $selectedBranchId,
            'activeRegister' => $activeRegister,
            'closedRegisters' => CashRegisterData::collect($closedPaginator, PaginatedDataCollection::class),
            'manualMovementTypes' => EnumOptionData::fromCases(CashMovementType::manualCases()),
            'paymentMethods' => EnumOptionData::fromCases(PaymentMethod::cases()),
            'filters' => $request->only('branch_id'),
        ]);
    }

    public function store(OpenCashRegisterRequest $request, OpenCashRegisterAction $openCashRegister): RedirectResponse
    {
        Gate::authorize('open', CashRegister::class);

        $register = $openCashRegister->handle($request->validated(), $request->user()?->id);

        return to_route('cash-registers.index', ['branch_id' => $register->branch_id])
            ->with('success', 'Caja abierta correctamente.');
    }

    public function show(CashRegister $cashRegister, CalculateCashRegisterSummaryAction $calculateSummary): Response
    {
        Gate::authorize('view', $cashRegister);

        $cashRegister->load([
            'branch:id,name',
            'openedBy:id,name',
            'closedBy:id,name',
            'movements.user:id,name',
            'movements.sale:id,sale_number',
        ]);

        $summary = $calculateSummary->handle($cashRegister);

        return Inertia::render('cash-registers/show', [
            'cashRegister' => CashRegisterData::fromModel($cashRegister, $summary),
        ]);
    }

    public function storeMovement(
        StoreCashMovementRequest $request,
        CashRegister $cashRegister,
        RecordCashMovementAction $recordMovement,
    ): RedirectResponse {
        Gate::authorize('recordMovement', $cashRegister);

        $recordMovement->handle($cashRegister, $request->validated(), $request->user()?->id);

        return to_route('cash-registers.index', ['branch_id' => $cashRegister->branch_id])
            ->with('success', 'Movimiento de caja registrado correctamente.');
    }

    public function close(
        CloseCashRegisterRequest $request,
        CashRegister $cashRegister,
        CloseCashRegisterAction $closeCashRegister,
    ): RedirectResponse {
        Gate::authorize('close', $cashRegister);

        $closed = $closeCashRegister->handle($cashRegister, $request->validated(), $request->user()?->id);

        return to_route('cash-registers.show', $closed)
            ->with('success', 'Caja cerrada correctamente.');
    }
}
