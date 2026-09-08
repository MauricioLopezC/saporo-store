<?php

namespace App\Http\Controllers\Branches;

use App\Actions\Branches\CreateBranchAction;
use App\Actions\Branches\DeleteBranchAction;
use App\Actions\Branches\UpdateBranchAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Branches\StoreBranchRequest;
use App\Http\Requests\Branches\UpdateBranchRequest;
use App\Models\Branches\Branch;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class BranchController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('branches/index', [
            'branches' => Branch::query()
                ->orderBy('name')
                ->paginate(15)
                ->withQueryString(),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('branches/create');
    }

    public function store(StoreBranchRequest $request, CreateBranchAction $createBranch): RedirectResponse
    {
        $createBranch->handle($request->validated());

        return to_route('branches.index')
            ->with('success', 'Sucursal registrada correctamente.');
    }

    public function edit(Branch $branch): Response
    {
        return Inertia::render('branches/edit', [
            'branch' => $branch,
        ]);
    }

    public function update(UpdateBranchRequest $request, Branch $branch, UpdateBranchAction $updateBranch): RedirectResponse
    {
        $updateBranch->handle($branch, $request->validated());

        return to_route('branches.index')
            ->with('success', 'Sucursal actualizada correctamente.');
    }

    public function destroy(Branch $branch, DeleteBranchAction $deleteBranch): RedirectResponse
    {
        $deleteBranch->handle($branch);

        return to_route('branches.index')
            ->with('success', 'Sucursal eliminada correctamente.');
    }
}
