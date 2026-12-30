<?php

namespace App\Mcp\Tools;

use App\Actions\Catalog\SearchProductsAction;
use App\Models\Catalog\Product;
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

#[Name('search_products')]
#[Description('Busca productos del catálogo por nombre, SKU, código de barras, categoría, proveedor o IDs específicos, con stock opcional por sucursal.')]
#[IsReadOnly]
class SearchProductsTool extends Tool
{
    public function __construct(
        public SearchProductsAction $searchProducts,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'q' => $schema->string()
                ->description('Texto a buscar en nombre, SKU o código de barras (prioriza coincidencia exacta de barcode y SKU).'),
            'branch_id' => $schema->integer()
                ->description('ID de sucursal para incluir el stock y ubicación de cada producto en esa sucursal.'),
            'supplier_id' => $schema->integer()
                ->description('Filtrar por ID de proveedor.'),
            'category_id' => $schema->integer()
                ->description('Filtrar por ID de categoría.'),
            'ids' => $schema->array()
                ->items($schema->integer())
                ->description('Lista de IDs de productos específicos a consultar (máximo 100).'),
            'active_only' => $schema->boolean()
                ->description('Si es true (por defecto), devuelve solo productos activos.')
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
            Gate::forUser($user)->authorize('viewAny', Product::class);
        } catch (AuthorizationException) {
            return Response::error('No tenés permisos para realizar esta operación.');
        }

        /**
         * @var array{
         *     q?: string|null,
         *     branch_id?: int|numeric-string|null,
         *     supplier_id?: int|numeric-string|null,
         *     category_id?: int|numeric-string|null,
         *     ids?: array<int, int|numeric-string>|null,
         *     active_only?: bool,
         *     limit?: int|numeric-string,
         * } $validated
         */
        $validated = $request->validate([
            'q' => ['nullable', 'string', 'max:255'],
            'branch_id' => ['nullable', 'integer', 'min:1'],
            'supplier_id' => ['nullable', 'integer', 'min:1'],
            'category_id' => ['nullable', 'integer', 'min:1'],
            'ids' => ['nullable', 'array', 'max:100'],
            'ids.*' => ['integer', 'min:1'],
            'active_only' => ['sometimes', 'boolean'],
            'limit' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        $branchId = isset($validated['branch_id']) ? (int) $validated['branch_id'] : null;

        $ids = isset($validated['ids'])
            ? array_values(array_map(static fn (int|string $id): int => (int) $id, $validated['ids']))
            : null;

        $products = $this->searchProducts->handle([
            'q' => $validated['q'] ?? null,
            'branch_id' => $branchId,
            'supplier_id' => isset($validated['supplier_id']) ? (int) $validated['supplier_id'] : null,
            'category_id' => isset($validated['category_id']) ? (int) $validated['category_id'] : null,
            'ids' => $ids,
            'active_only' => array_key_exists('active_only', $validated) ? (bool) $validated['active_only'] : true,
            'limit' => isset($validated['limit']) ? (int) $validated['limit'] : 20,
        ]);

        $canViewCost = Gate::forUser($user)->allows('viewCost', Product::class);

        $items = $products->map(function (Product $product) use ($canViewCost, $branchId): array {
            $item = [
                'id' => $product->id,
                'name' => $product->name,
                'sku' => $product->sku,
                'barcode' => $product->barcode,
                'price' => (string) $product->price,
                'unit' => $product->unit->value,
                'category_id' => $product->category_id,
                'supplier_id' => $product->supplier_id,
                'is_active' => $product->is_active,
            ];

            if ($canViewCost) {
                $item['cost'] = $product->cost !== null ? (string) $product->cost : null;
            }

            if ($branchId !== null) {
                $branchStock = $product->productStock->first();

                $item['branch_stock'] = $branchStock !== null
                    ? [
                        'branch_id' => $branchStock->branch_id,
                        'stock' => (string) $branchStock->stock,
                        'location' => $branchStock->location,
                    ]
                    : null;
            }

            return $item;
        })->values()->all();

        return Response::structured([
            'count' => count($items),
            'products' => $items,
        ]);
    }
}
