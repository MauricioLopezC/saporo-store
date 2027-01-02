<?php

namespace App\Mcp\Tools;

use App\Actions\Inventory\BulkApplyStockMovementsAction;
use App\Models\Inventory\StockMovement;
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

#[Name('bulk_adjust_stock')]
#[Description('Simula (dry_run: true por defecto) o aplica (dry_run: false) movimientos masivos de stock (entradas IN, salidas OUT o ajustes ADJUSTMENT) en una sucursal (máximo 100 ítems por llamada).')]
class BulkAdjustStockTool extends Tool
{
    public function __construct(
        public BulkApplyStockMovementsAction $bulkApplyStockMovements,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'branch_id' => $schema->integer()
                ->description('ID de la sucursal donde se registrarán los movimientos de stock.')
                ->min(1)
                ->required(),
            'dry_run' => $schema->boolean()
                ->description('Si es true (por defecto), solo previsualiza los movimientos sin modificar la base de datos. Usar false solo tras confirmación explícita del usuario.')
                ->default(true),
            'default_reason' => $schema->string()
                ->description('Motivo por defecto para los movimientos que no indiquen su propio reason (máximo 255 caracteres).'),
            'skip_invalid' => $schema->boolean()
                ->description('Si es true y dry_run es false, aplica los movimientos válidos omitiendo los que tengan errores. Por defecto es false (aborta todo el lote ante cualquier error).')
                ->default(false),
            'items' => $schema->array()
                ->description('Lista de movimientos de stock a registrar (máximo 100 ítems por llamada).')
                ->items($schema->object([
                    'product_id' => $schema->integer()
                        ->description('ID del producto (prioridad 1 si se envía).'),
                    'sku' => $schema->string()
                        ->description('SKU del producto (prioridad 2 si no se envía product_id).'),
                    'barcode' => $schema->string()
                        ->description('Código de barras del producto (prioridad 3 si no se envía product_id ni sku).'),
                    'type' => $schema->string()
                        ->enum(['IN', 'OUT', 'ADJUSTMENT'])
                        ->description('Tipo de movimiento: IN (entrada), OUT (salida) o ADJUSTMENT (ajuste positivo o negativo). Por defecto IN.')
                        ->default('IN'),
                    'quantity' => $schema->number()
                        ->description('Cantidad del movimiento (distinta de 0; positiva para IN y OUT, positiva o negativa para ADJUSTMENT).')
                        ->required(),
                    'reason' => $schema->string()
                        ->description('Motivo específico del movimiento (si se omite, se usa default_reason).'),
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
            Gate::forUser($user)->authorize('adjust', StockMovement::class);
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
         *     dry_run?: bool,
         *     default_reason?: string|null,
         *     skip_invalid?: bool,
         *     items: array<int, array<string, mixed>>,
         * } $validated
         */
        $validated = $request->validate([
            'branch_id' => ['required', 'integer', 'min:1'],
            'dry_run' => ['sometimes', 'boolean'],
            'default_reason' => ['nullable', 'string', 'max:255'],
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

        $result = $this->bulkApplyStockMovements->handle(
            branchId: (int) $validated['branch_id'],
            items: array_values($validated['items']),
            dryRun: $dryRun,
            defaultReason: $validated['default_reason'] ?? null,
            userId: $user->id,
            skipInvalid: $skipInvalid,
        );

        /** @var array<string, mixed> $structured */
        $structured = $result->toArray();

        return Response::structured($structured);
    }
}
