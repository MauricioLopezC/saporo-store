<?php

namespace App\Mcp\Tools;

use App\Actions\Purchases\ImportSupplierPurchaseAction;
use App\Models\Purchases\Purchase;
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

#[Name('import_supplier_purchase')]
#[Description('Simula (dry_run: true por defecto) o crea (dry_run: false) una compra a proveedor a partir de una factura o remito, con opción de recibirla inmediatamente y actualizar costos (máximo 100 ítems por llamada).')]
class ImportSupplierPurchaseTool extends Tool
{
    public function __construct(
        public ImportSupplierPurchaseAction $importSupplierPurchase,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'branch_id' => $schema->integer()
                ->description('ID de la sucursal que recibe la compra.')
                ->min(1)
                ->required(),
            'supplier_id' => $schema->integer()
                ->description('ID del proveedor (obligatorio si no se indica supplier_name).')
                ->min(1),
            'supplier_name' => $schema->string()
                ->description('Nombre exacto del proveedor (case-insensitive; obligatorio si no se indica supplier_id).'),
            'invoice_number' => $schema->string()
                ->description('Número de factura o remito del proveedor (opcional).'),
            'notes' => $schema->string()
                ->description('Notas u observaciones de la compra (opcional).'),
            'receive_immediately' => $schema->boolean()
                ->description('Si es true, recibe la compra inmediatamente e ingresa el stock a la sucursal. Por defecto false (queda en estado borrador).')
                ->default(false),
            'update_product_cost' => $schema->boolean()
                ->description('Si es true junto con receive_immediately: true, actualiza el costo de cada producto con el unit_cost indicado. Por defecto false.')
                ->default(false),
            'dry_run' => $schema->boolean()
                ->description('Si es true (por defecto), solo previsualiza la compra y valida productos/totales sin modificar la base de datos. Usar false solo tras confirmación explícita del usuario.')
                ->default(true),
            'items' => $schema->array()
                ->description('Lista de ítems de la factura o remito de compra (máximo 100 ítems por llamada).')
                ->items($schema->object([
                    'product_id' => $schema->integer()
                        ->description('ID del producto (prioridad 1 si se envía).'),
                    'sku' => $schema->string()
                        ->description('SKU del producto (prioridad 2 si no se envía product_id).'),
                    'barcode' => $schema->string()
                        ->description('Código de barras del producto (prioridad 3 si no se envía product_id ni sku).'),
                    'quantity' => $schema->number()
                        ->description('Cantidad comprada (> 0).')
                        ->required(),
                    'unit_cost' => $schema->number()
                        ->description('Costo unitario de compra (>= 0).')
                        ->min(0)
                        ->required(),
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

        $receiveImmediatelyInput = (bool) $request->get('receive_immediately', false);

        try {
            Gate::forUser($user)->authorize('create', Purchase::class);

            if ($receiveImmediatelyInput) {
                Gate::forUser($user)->authorize('receive', new Purchase);
            }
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
         *     supplier_id?: int|numeric-string|null,
         *     supplier_name?: string|null,
         *     invoice_number?: string|null,
         *     notes?: string|null,
         *     receive_immediately?: bool,
         *     update_product_cost?: bool,
         *     dry_run?: bool,
         *     items: array<int, array<string, mixed>>,
         * } $validated
         */
        $validated = $request->validate([
            'branch_id' => ['required', 'integer', 'min:1'],
            'supplier_id' => ['nullable', 'integer', 'min:1'],
            'supplier_name' => ['nullable', 'string', 'max:255'],
            'invoice_number' => ['nullable', 'string', 'max:100'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'receive_immediately' => ['sometimes', 'boolean'],
            'update_product_cost' => ['sometimes', 'boolean'],
            'dry_run' => ['sometimes', 'boolean'],
            'items' => ['required', 'array', 'min:1'],
            'items.*' => ['array'],
        ]);

        if (count($validated['items']) > 100) {
            return Response::error('El lote excede el máximo de 100 ítems por llamada. Dividilo en bloques de hasta 100 registros.');
        }

        $receiveImmediately = array_key_exists('receive_immediately', $validated)
            ? (bool) $validated['receive_immediately']
            : false;

        if ($receiveImmediately && ! $receiveImmediatelyInput) {
            try {
                Gate::forUser($user)->authorize('receive', new Purchase);
            } catch (AuthorizationException) {
                return Response::error('No tenés permisos para realizar esta operación.');
            }
        }

        $dryRun = array_key_exists('dry_run', $validated)
            ? (bool) $validated['dry_run']
            : true;

        $payload = [
            'branch_id' => (int) $validated['branch_id'],
            'supplier_id' => isset($validated['supplier_id']) ? (int) $validated['supplier_id'] : null,
            'supplier_name' => $validated['supplier_name'] ?? null,
            'invoice_number' => $validated['invoice_number'] ?? null,
            'notes' => $validated['notes'] ?? null,
            'receive_immediately' => $receiveImmediately,
            'update_product_cost' => array_key_exists('update_product_cost', $validated)
                ? (bool) $validated['update_product_cost']
                : false,
            'items' => array_values($validated['items']),
        ];

        $result = $this->importSupplierPurchase->handle(
            payload: $payload,
            dryRun: $dryRun,
            userId: $user->id,
        );

        /** @var array<string, mixed> $structured */
        $structured = $result->toArray();

        return Response::structured($structured);
    }
}
