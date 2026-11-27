<?php

namespace App\Http\Controllers\Suppliers;

use App\Actions\Suppliers\CreateSupplierAction;
use App\Actions\Suppliers\DeleteSupplierAction;
use App\Actions\Suppliers\UpdateSupplierAction;
use App\Data\Suppliers\SupplierData;
use App\Http\Controllers\Controller;
use App\Http\Requests\Suppliers\StoreSupplierRequest;
use App\Http\Requests\Suppliers\UpdateSupplierRequest;
use App\Models\Suppliers\Supplier;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\LaravelData\PaginatedDataCollection;

class SupplierController extends Controller
{
    public function index(): Response
    {
        $paginator = Supplier::query()
            ->orderBy('name')
            ->paginate(15)
            ->withQueryString();

        return Inertia::render('suppliers/index', [
            'suppliers' => SupplierData::collect($paginator, PaginatedDataCollection::class),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('suppliers/create');
    }

    public function store(StoreSupplierRequest $request, CreateSupplierAction $createSupplier): RedirectResponse
    {
        $createSupplier->handle($request->validated());

        return to_route('suppliers.index')
            ->with('success', 'Proveedor registrado correctamente.');
    }

    public function edit(Supplier $supplier): Response
    {
        return Inertia::render('suppliers/edit', [
            'supplier' => SupplierData::from($supplier),
        ]);
    }

    public function update(UpdateSupplierRequest $request, Supplier $supplier, UpdateSupplierAction $updateSupplier): RedirectResponse
    {
        $updateSupplier->handle($supplier, $request->validated());

        return to_route('suppliers.index')
            ->with('success', 'Proveedor actualizado correctamente.');
    }

    public function destroy(Supplier $supplier, DeleteSupplierAction $deleteSupplier): RedirectResponse
    {
        $deleteSupplier->handle($supplier);

        return to_route('suppliers.index')
            ->with('success', 'Proveedor eliminado correctamente.');
    }
}
