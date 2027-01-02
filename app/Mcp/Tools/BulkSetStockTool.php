<?php

namespace App\Mcp\Tools;

use App\Actions\Inventory\BulkUpsertProductStockAction;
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

#[Name('bulk_set_stock')]
#[Description('Simula (dry_run: true por defecto) o aplica (dry_run: false) la asignación masiva de stock por sucursal generando movimientos de stock auditados por cada alta inicial o diferencia (máximo 100 ítems por llamada).')]
class BulkSetStockTool extends Tool
{
    public function __construct(
        public BulkUpsertProductStockAction $bulkUpsertProductStock,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'branch_id' => $schema->integer()
                ->description('ID de la sucursal donde se actualizará el stock.')
                ->min(1)
                ->required(),
            'default_reason' => $schema->string()
                ->description('Motivo por defecto para los movimientos generados (obligatorio si algún ítem inicializa o modifica stock y no trae su propio reason). Ej: "Conteo físico inicial".')
                ->max(255),
            'dry_run' => $schema->boolean()
                ->description('Si es true (por defecto), solo previsualiza los cambios y movimientos sin modificar la base de datos. Usar false solo tras confirmación explícita del usuario.')
                ->default(true),
            'skip_invalid' => $schema->boolean()
                ->description('Si es true y dry_run es false, aplica las filas válidas omitiendo las que tengan errores. Por defecto es false (aborta todo el lote ante cualquier error).')
                ->default(false),
            'items' => $schema->array()
                ->description('Lista de registros de stock a establecer (máximo 100 ítems por llamada).')
                ->items($schema->object([
                    'product_id' => $schema->integer()
                        ->description('ID del producto (prioridad 1 si se envía).'),
                    'sku' => $schema->string()
                        ->description('SKU del producto (prioridad 2 si no se envía product_id).'),
                    'barcode' => $schema->string()
                        ->description('Código de barras del producto (prioridad 3 si no se envía product_id ni sku).'),
                    'quantity' => $schema->number()
                        ->description('Stock objetivo a establecer (>= 0).')
                        ->min(0)
                        ->required(),
                    'min_stock' => $schema->number()
                        ->description('Stock mínimo de alerta (>= 0). Opcional; si se omite conserva el valor actual o 0 si es nuevo.')
                        ->min(0),
                    'location' => $schema->string()
                        ->description('Ubicación física en depósito o góndola (opcional).'),
                    'reason' => $schema->string()
                        ->description('Motivo del movimiento para este ítem (sobrescribe default_reason).')
                        ->max(255),
                ]))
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
            Gate::forUser($user)->authorize('create', ProductStock::class);
            Gate::forUser($user)->authorize('update', new ProductStock);
        } catch (AuthorizationException) {
            return Response::error('No tenés permisos para realizar esta operación.');
        }

        $rawItems = $request->get('items');

        if (is_array($rawItems) && count($rawItems) > 100) {
            return Response::error('El lote excede el máximo de 100 ítems por llamada. Dividilo en bloques de hasta 100 registros.');
        }

        /**
         * @var array{
         *     branch_id: int|numeric-string,
         *     default_reason?: string|null,
         *     reason?: string|null,
         *     dry_run?: bool,
         *     skip_invalid?: bool,
         *     items: array<int, array<string, mixed>>,
         * } $validated
         */
        $validated = $request->validate([
            'branch_id' => ['required', 'integer', 'min:1'],
            'default_reason' => ['nullable', 'string', 'max:255'],
            'reason' => ['nullable', 'string', 'max:255'],
            'dry_run' => ['sometimes', 'boolean'],
            'skip_invalid' => ['sometimes', 'boolean'],
            'items' => ['required', 'array', 'min:1'],
            'items.*' => ['array'],
        ]);

        if (count($validated['items']) > 100) {
            return Response::error('El lote excede el máximo de 100 ítems por llamada. Dividilo en bloques de hasta 100 registros.');
        }

        $dryRun = array_key_exists('dry_run', $validated)
            ? (bool) $validated['dry_run']
            : true;

        $skipInvalid = array_key_exists('skip_invalid', $validated)
            ? (bool) $validated['skip_invalid']
            : false;

        $defaultReason = $validated['default_reason'] ?? $validated['reason'] ?? null;

        $result = $this->bulkUpsertProductStock->handle(
            branchId: (int) $validated['branch_id'],
            items: array_values($validated['items']),
            dryRun: $dryRun,
            skipInvalid: $skipInvalid,
            defaultReason: is_string($defaultReason) ? $defaultReason : null,
            userId: $user->id,
        );

        /** @var array<string, mixed> $structured */
        $structured = $result->toArray();

        return Response::structured($structured);
    }
}
