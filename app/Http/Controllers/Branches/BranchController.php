<?php

namespace App\Http\Controllers\Branches;

use App\Actions\Branches\CreateBranchAction;
use App\Actions\Branches\DeleteBranchAction;
use App\Actions\Branches\UpdateBranchAction;
use App\Data\Branches\BranchData;
use App\Http\Controllers\Controller;
use App\Http\Requests\Branches\StoreBranchRequest;
use App\Http\Requests\Branches\UpdateBranchRequest;
use App\Models\Branches\Branch;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\LaravelData\PaginatedDataCollection;

class BranchController extends Controller
{
    public function index(): Response
    {
        Gate::authorize('viewAny', Branch::class);

        $paginator = Branch::query()
            ->orderBy('name')
            ->paginate(15)
            ->withQueryString();

        return Inertia::render('branches/index', [
            'branches' => BranchData::collect($paginator, PaginatedDataCollection::class),
        ]);
    }

    public function create(): Response
    {
        Gate::authorize('create', Branch::class);

        return Inertia::render('branches/create');
    }

    public function store(StoreBranchRequest $request, CreateBranchAction $createBranch): RedirectResponse
    {
        Gate::authorize('create', Branch::class);

        $createBranch->handle($request->validated());

        return to_route('branches.index')
            ->with('success', 'Sucursal registrada correctamente.');
    }

    public function edit(Branch $branch): Response
    {
        Gate::authorize('update', $branch);

        return Inertia::render('branches/edit', [
            'branch' => BranchData::from($branch),
        ]);
    }

    public function update(UpdateBranchRequest $request, Branch $branch, UpdateBranchAction $updateBranch): RedirectResponse
    {
        Gate::authorize('update', $branch);

        $updateBranch->handle($branch, $request->validated());

        return to_route('branches.index')
            ->with('success', 'Sucursal actualizada correctamente.');
    }

    public function destroy(Branch $branch, DeleteBranchAction $deleteBranch): RedirectResponse
    {
        Gate::authorize('delete', $branch);

        $deleteBranch->handle($branch);

        return to_route('branches.index')
            ->with('success', 'Sucursal eliminada correctamente.');
    }
}
