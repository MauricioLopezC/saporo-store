<?php

namespace App\Mcp\Tools;

use App\Actions\Customers\SearchCustomersAction;
use App\Models\Customers\Customer;
use App\Models\Users\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\Gate;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('search_customers')]
#[Description('Busca clientes por nombre, email o teléfono para consultarlos o evitar duplicados antes de una carga masiva.')]
#[IsReadOnly]
class SearchCustomersTool extends Tool
{
    public function __construct(
        public SearchCustomersAction $searchCustomers,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'q' => $schema->string()
                ->description('Texto a buscar en nombre, email o teléfono.'),
            'active_only' => $schema->boolean()
                ->description('Si es true (por defecto), devuelve solo clientes activos.')
                ->default(true),
            'limit' => $schema->integer()
                ->description('Cantidad máxima de resultados (entre 1 y 100, por defecto 20).')
                ->min(1)
                ->max(100)
                ->default(20),
        ];
    }

    public function handle(Request $request): Response|ResponseFactory
    {
        $user = $request->user();

        if (! $user instanceof User) {
            return Response::error('Unauthenticated.');
        }

        try {
            Gate::forUser($user)->authorize('viewAny', Customer::class);
        } catch (AuthorizationException) {
            return Response::error('No tenés permisos para realizar esta operación.');
        }

        /**
         * @var array{
         *     q?: string|null,
         *     active_only?: bool,
         *     limit?: int|numeric-string,
         * } $validated
         */
        $validated = $request->validate([
            'q' => ['nullable', 'string', 'max:255'],
            'active_only' => ['sometimes', 'boolean'],
            'limit' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        $customers = $this->searchCustomers->handle([
            'q' => $validated['q'] ?? null,
            'active_only' => array_key_exists('active_only', $validated) ? (bool) $validated['active_only'] : true,
            'limit' => isset($validated['limit']) ? (int) $validated['limit'] : 20,
        ]);

        $items = $customers->map(fn (Customer $customer): array => [
            'id' => $customer->id,
            'name' => $customer->name,
            'email' => $customer->email,
            'phone' => $customer->phone,
            'address' => $customer->address,
            'is_active' => (bool) $customer->is_active,
        ])->values()->all();

        return Response::structured([
            'count' => count($items),
            'customers' => $items,
        ]);
    }
}
