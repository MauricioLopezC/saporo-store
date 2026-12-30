<?php

namespace App\Mcp\Tools;

use App\Actions\Catalog\BulkUpsertProductsAction;
use App\Enums\ProductUnit;
use App\Models\Catalog\Product;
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

#[Name('bulk_upsert_products')]
#[Description('Simula (dry_run: true por defecto) o aplica (dry_run: false) la creación o actualización masiva de productos (match por SKU, código de barras u opcionalmente nombre), con soporte opcional de stock inicial por sucursal. Máximo 100 ítems por llamada.')]
class BulkUpsertProductsTool extends Tool
{
    public function __construct(
        public BulkUpsertProductsAction $bulkUpsertProducts,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        $unitValues = array_map(
            static fn (ProductUnit $unit): string => $unit->value,
            ProductUnit::cases(),
        );

        return [
            'dry_run' => $schema->boolean()
                ->description('Si es true (por defecto), solo simula los cambios sin modificar la base de datos. Usar false solo tras confirmación explícita del usuario.')
                ->default(true),
            'match_by_name' => $schema->boolean()
                ->description('Si es true, intenta emparejar productos existentes por nombre exacto (sin distinguir mayúsculas) cuando no haya coincidencia por SKU o código de barras.')
                ->default(false),
            'branch_id' => $schema->integer()
                ->description('ID de sucursal donde cargar stock inicial cuando algún ítem incluya initial_stock, min_stock o location.'),
            'skip_invalid' => $schema->boolean()
                ->description('Si es true y dry_run es false, persiste las filas válidas y omite las que tengan errores. Si es false (por defecto), aborta el lote completo ante cualquier error.')
                ->default(false),
            'items' => $schema->array()
                ->items($schema->object([
                    'sku' => $schema->string()
                        ->description('Código SKU único del producto (máximo 50 caracteres; se autogenera al crear si se omite).'),
                    'barcode' => $schema->string()
                        ->description('Código de barras único del producto (máximo 50 caracteres).'),
                    'name' => $schema->string()
                        ->description('Nombre del producto (obligatorio al crear, máximo 200 caracteres).'),
                    'description' => $schema->string()
                        ->description('Descripción opcional del producto.'),
                    'price' => $schema->number()
                        ->description('Precio de venta del producto (obligatorio al crear, mayor o igual a 0).'),
                    'cost' => $schema->number()
                        ->description('Costo del producto (mayor o igual a 0).'),
                    'unit' => $schema->string()
                        ->enum($unitValues)
                        ->description('Unidad de medida del producto (obligatoria al crear).'),
                    'category_id' => $schema->integer()
                        ->description('ID de categoría existente (usar category_id o category_name).'),
                    'category_name' => $schema->string()
                        ->description('Nombre de categoría existente (alternativa a category_id).'),
                    'supplier_id' => $schema->integer()
                        ->description('ID de proveedor existente.'),
                    'supplier_name' => $schema->string()
                        ->description('Nombre de proveedor existente (alternativa a supplier_id).'),
                    'is_active' => $schema->boolean()
                        ->description('Indica si el producto está activo (por defecto true al crear).'),
                    'initial_stock' => $schema->number()
                        ->description('Stock inicial en la sucursal indicada por branch_id (requiere branch_id).'),
                    'min_stock' => $schema->number()
                        ->description('Stock mínimo de alerta en la sucursal indicada por branch_id (requiere branch_id).'),
                    'location' => $schema->string()
                        ->description('Ubicación física en depósito/estantería (máximo 100 caracteres; requiere branch_id).'),
                ]))
                ->min(1)
                ->max(100)
                ->description('Lista de productos a crear o actualizar (máximo 100 ítems por llamada).')
                ->required(),
        ];
    }

    public function handle(Request $request): Response|ResponseFactory
    {
        $user = $request->user();

        if (! $user instanceof User) {
            return Response::error('Unauthenticated.');
        }

        try {
            Gate::forUser($user)->authorize('create', Product::class);
            Gate::forUser($user)->authorize('update', new Product);
        } catch (AuthorizationException) {
            return Response::error('No tenés permisos para realizar esta operación.');
        }

        $rawItems = $request->get('items');

        if (is_array($rawItems) && count($rawItems) > 100) {
            return Response::error('El lote excede el máximo de 100 ítems por llamada. Dividilo en bloques de hasta 100 registros.');
        }

        /**
         * @var array{
         *     dry_run?: bool,
         *     match_by_name?: bool,
         *     branch_id?: int|numeric-string|null,
         *     skip_invalid?: bool,
         *     items: array<int, array<string, mixed>>,
         * } $validated
         */
        $validated = $request->validate([
            'dry_run' => ['sometimes', 'boolean'],
            'match_by_name' => ['sometimes', 'boolean'],
            'branch_id' => ['nullable', 'integer'],
            'skip_invalid' => ['sometimes', 'boolean'],
            'items' => ['required', 'array', 'min:1'],
            'items.*' => ['array'],
        ]);

        $items = array_values($validated['items']);

        if ($this->hasStockFields($items)) {
            try {
                Gate::forUser($user)->authorize('create', ProductStock::class);
            } catch (AuthorizationException) {
                return Response::error('No tenés permisos para realizar esta operación.');
            }
        }

        $dryRun = array_key_exists('dry_run', $validated)
            ? (bool) $validated['dry_run']
            : true;

        $matchByName = array_key_exists('match_by_name', $validated)
            ? (bool) $validated['match_by_name']
            : false;

        $branchId = isset($validated['branch_id'])
            ? (int) $validated['branch_id']
            : null;

        $skipInvalid = array_key_exists('skip_invalid', $validated)
            ? (bool) $validated['skip_invalid']
            : false;

        $result = $this->bulkUpsertProducts->handle(
            items: $items,
            dryRun: $dryRun,
            matchByName: $matchByName,
            branchId: $branchId,
            userId: $user->id,
            skipInvalid: $skipInvalid,
        );

        /** @var array<string, mixed> $payload */
        $payload = $result->toArray();

        return Response::structured($payload);
    }

    /**
     * @param  array<int, array<string, mixed>>  $items
     */
    private function hasStockFields(array $items): bool
    {
        foreach ($items as $item) {
            foreach (['initial_stock', 'min_stock', 'location'] as $field) {
                if (! array_key_exists($field, $item) || $item[$field] === null) {
                    continue;
                }

                if (is_string($item[$field]) && trim($item[$field]) === '') {
                    continue;
                }

                return true;
            }
        }

        return false;
    }
}
