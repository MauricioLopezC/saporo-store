<?php

namespace App\Http\Controllers\Customers;

use App\Actions\Customers\CreateCustomerAction;
use App\Actions\Customers\DeleteCustomerAction;
use App\Actions\Customers\UpdateCustomerAction;
use App\Data\Customers\CustomerData;
use App\Data\Shared\OptionData;
use App\Http\Controllers\Controller;
use App\Http\Requests\Customers\StoreCustomerRequest;
use App\Http\Requests\Customers\UpdateCustomerRequest;
use App\Models\Customers\Customer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\LaravelData\PaginatedDataCollection;

class CustomerController extends Controller
{
    public function search(Request $request): JsonResponse
    {
        $q = trim((string) $request->input('q', ''));

        $customers = Customer::query()
            ->where('is_active', true)
            ->when($q !== '', fn ($query) => $query->where(
                fn ($subQuery) => $subQuery->where('name', 'like', "%{$q}%")
                    ->orWhere('email', 'like', "%{$q}%")
                    ->orWhere('phone', 'like', "%{$q}%")
            ))
            ->orderBy('name')
            ->limit(20)
            ->get(['id', 'name']);

        return response()->json(OptionData::collect($customers));
    }

    public function index(): Response
    {
        $paginator = Customer::query()
            ->orderBy('name')
            ->paginate(15)
            ->withQueryString();

        return Inertia::render('customers/index', [
            'customers' => CustomerData::collect($paginator, PaginatedDataCollection::class),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('customers/create');
    }

    public function store(StoreCustomerRequest $request, CreateCustomerAction $createCustomer): RedirectResponse
    {
        $createCustomer->handle($request->validated());

        return to_route('customers.index')
            ->with('success', 'Cliente registrado correctamente.');
    }

    public function show(Customer $customer): Response
    {
        return Inertia::render('customers/show', [
            'customer' => CustomerData::from($customer),
        ]);
    }

    public function edit(Customer $customer): Response
    {
        return Inertia::render('customers/edit', [
            'customer' => CustomerData::from($customer),
        ]);
    }

    public function update(UpdateCustomerRequest $request, Customer $customer, UpdateCustomerAction $updateCustomer): RedirectResponse
    {
        $updateCustomer->handle($customer, $request->validated());

        return to_route('customers.index')
            ->with('success', 'Cliente actualizado correctamente.');
    }

    public function destroy(Customer $customer, DeleteCustomerAction $deleteCustomer): RedirectResponse
    {
        $deleteCustomer->handle($customer);

        return to_route('customers.index')
            ->with('success', 'Cliente eliminado correctamente.');
    }
}
