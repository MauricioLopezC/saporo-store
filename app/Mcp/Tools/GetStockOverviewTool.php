<?php

namespace App\Mcp\Tools;

use App\Actions\Inventory\GetProductStockOverviewAction;
use App\Models\Inventory\ProductStock;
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

#[Name('get_stock_overview')]
#[Description('Consulta el stock actual por sucursal, stock mínimo, ubicación y alertas de bajo stock.')]
#[IsReadOnly]
class GetStockOverviewTool extends Tool
{
    public function __construct(
        public GetProductStockOverviewAction $getProductStockOverview,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'search' => $schema->string()
                ->description('Texto a buscar en nombre de producto, SKU o ubicación.'),
            'branch_id' => $schema->integer()
                ->description('Filtrar por ID de sucursal.'),
            'low_stock' => $schema->boolean()
                ->description('Si es true, devuelve únicamente registros donde stock <= min_stock.')
                ->default(false),
            'limit' => $schema->integer()
                ->description('Cantidad máxima de resultados (entre 1 y 200, por defecto 50).')
                ->min(1)
                ->max(200)
                ->default(50),
        ];
    }

    public function handle(Request $request): Response|ResponseFactory
    {
        $user = $request->user();

        if (! $user instanceof User) {
            return Response::error('Unauthenticated.');
        }

        try {
            Gate::forUser($user)->authorize('viewAny', ProductStock::class);
        } catch (AuthorizationException) {
            return Response::error('No tenés permisos para realizar esta operación.');
        }

        /**
         * @var array{
         *     search?: string|null,
         *     branch_id?: int|numeric-string|null,
         *     low_stock?: bool,
         *     limit?: int|numeric-string,
         * } $validated
         */
        $validated = $request->validate([
            'search' => ['nullable', 'string', 'max:255'],
            'branch_id' => ['nullable', 'integer', 'min:1'],
            'low_stock' => ['sometimes', 'boolean'],
            'limit' => ['sometimes', 'integer', 'min:1', 'max:200'],
        ]);

        $limit = isset($validated['limit']) ? (int) $validated['limit'] : 50;

        $records = $this->getProductStockOverview->handle([
            'search' => $validated['search'] ?? null,
            'branch_id' => isset($validated['branch_id']) ? (int) $validated['branch_id'] : null,
            'low_stock' => array_key_exists('low_stock', $validated) ? (bool) $validated['low_stock'] : false,
        ], $limit);

        $items = $records->map(fn (ProductStock $record): array => [
            'id' => $record->id,
            'product_id' => $record->product_id,
            'product_name' => $record->product?->name,
            'product_sku' => $record->product?->sku,
            'branch_id' => $record->branch_id,
            'branch_name' => $record->branch?->name,
            'stock' => (string) $record->stock,
            'min_stock' => (string) $record->min_stock,
            'is_low_stock' => (float) $record->stock <= (float) $record->min_stock,
            'location' => $record->location,
        ])->values()->all();

        return Response::structured([
            'count' => count($items),
            'items' => $items,
        ]);
    }
}
