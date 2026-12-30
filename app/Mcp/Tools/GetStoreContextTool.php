<?php

namespace App\Mcp\Tools;

use App\Actions\Catalog\GetCatalogTaxonomyAction;
use App\Models\Branches\Branch;
use App\Models\Catalog\Category;
use App\Models\Catalog\Product;
use App\Models\Customers\Customer;
use App\Models\Inventory\ProductStock;
use App\Models\Purchases\Purchase;
use App\Models\Suppliers\Supplier;
use App\Models\Users\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\Gate;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('get_store_context')]
#[Description('Devuelve el contexto actual del negocio: sucursales activas, categorías, proveedores, unidades de producto (ProductUnit), sucursal por defecto del usuario, rol y permisos disponibles.')]
#[IsReadOnly]
class GetStoreContextTool extends Tool
{
    public function __construct(
        public GetCatalogTaxonomyAction $getCatalogTaxonomy,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'active_only' => $schema->boolean()
                ->description('Si es true (por defecto), devuelve solo sucursales, categorías y proveedores activos.')
                ->default(true),
        ];
    }

    public function handle(Request $request): Response|ResponseFactory
    {
        $user = $request->user();

        if (! $user instanceof User) {
            return Response::error('Unauthenticated.');
        }

        $validated = $request->validate([
            'active_only' => ['sometimes', 'boolean'],
        ]);

        $activeOnly = array_key_exists('active_only', $validated)
            ? (bool) $validated['active_only']
            : true;

        $taxonomy = $this->getCatalogTaxonomy->handle($activeOnly);
        $gate = Gate::forUser($user);

        return Response::structured([
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'role' => $user->role->value,
                'default_branch_id' => $user->default_branch_id,
            ],
            'permissions' => [
                'can_manage_products' => $gate->allows('create', Product::class),
                'can_view_cost' => $gate->allows('viewCost', Product::class),
                'can_manage_categories' => $gate->allows('create', Category::class),
                'can_manage_suppliers' => $gate->allows('create', Supplier::class),
                'can_manage_customers' => $gate->allows('create', Customer::class),
                'can_manage_stock' => $gate->allows('create', ProductStock::class),
                'can_bulk_update_prices' => $gate->allows('bulkUpdatePrices', Product::class),
                'can_create_purchases' => $gate->allows('create', Purchase::class),
            ],
            'branches' => $taxonomy['branches']
                ->map(fn (Branch $branch): array => [
                    'id' => $branch->id,
                    'name' => $branch->name,
                    'is_active' => (bool) $branch->is_active,
                ])
                ->values()
                ->all(),
            'categories' => $taxonomy['categories']
                ->map(fn (Category $category): array => [
                    'id' => $category->id,
                    'name' => $category->name,
                    'is_active' => (bool) $category->is_active,
                ])
                ->values()
                ->all(),
            'suppliers' => $taxonomy['suppliers']
                ->map(fn (Supplier $supplier): array => [
                    'id' => $supplier->id,
                    'name' => $supplier->name,
                    'is_active' => (bool) $supplier->is_active,
                ])
                ->values()
                ->all(),
            'product_units' => $taxonomy['units'],
        ]);
    }
}
