<?php

namespace App\Mcp\Tools;

use App\Actions\Suppliers\BulkUpsertSuppliersAction;
use App\Models\Suppliers\Supplier;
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

#[Name('bulk_upsert_suppliers')]
#[Description('Simula (dry_run: true por defecto) o aplica (dry_run: false) la creación o actualización masiva de proveedores (match por email o nombre). Máximo 100 ítems por llamada.')]
class BulkUpsertSuppliersTool extends Tool
{
    public function __construct(
        public BulkUpsertSuppliersAction $bulkUpsertSuppliers,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'dry_run' => $schema->boolean()
                ->description('Si es true (por defecto), solo simula los cambios sin modificar la base de datos. Usar false solo tras confirmación explícita del usuario.')
                ->default(true),
            'skip_invalid' => $schema->boolean()
                ->description('Si es true y dry_run es false, persiste las filas válidas y omite las que tengan errores. Si es false (por defecto), aborta el lote completo ante cualquier error.')
                ->default(false),
            'items' => $schema->array()
                ->items($schema->object([
                    'name' => $schema->string()
                        ->description('Nombre del proveedor (obligatorio al crear, máximo 150 caracteres; opcional al actualizar si se identifica por email).'),
                    'contact_name' => $schema->string()
                        ->description('Nombre de contacto del proveedor (máximo 150 caracteres).'),
                    'email' => $schema->string()
                        ->description('Correo electrónico del proveedor (máximo 150 caracteres).'),
                    'phone' => $schema->string()
                        ->description('Teléfono del proveedor (máximo 20 caracteres).'),
                    'address' => $schema->string()
                        ->description('Dirección del proveedor (máximo 255 caracteres).'),
                    'is_active' => $schema->boolean()
                        ->description('Indica si el proveedor está activo (por defecto true al crear).'),
                ]))
                ->min(1)
                ->max(100)
                ->description('Lista de proveedores a crear o actualizar (máximo 100 ítems por llamada).')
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
            Gate::forUser($user)->authorize('create', Supplier::class);
            Gate::forUser($user)->authorize('update', new Supplier);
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
         *     skip_invalid?: bool,
         *     items: array<int, array<string, mixed>>,
         * } $validated
         */
        $validated = $request->validate([
            'dry_run' => ['sometimes', 'boolean'],
            'skip_invalid' => ['sometimes', 'boolean'],
            'items' => ['required', 'array', 'min:1'],
            'items.*' => ['array'],
        ]);

        $dryRun = array_key_exists('dry_run', $validated)
            ? (bool) $validated['dry_run']
            : true;

        $skipInvalid = array_key_exists('skip_invalid', $validated)
            ? (bool) $validated['skip_invalid']
            : false;

        $result = $this->bulkUpsertSuppliers->handle(
            items: array_values($validated['items']),
            dryRun: $dryRun,
            skipInvalid: $skipInvalid,
        );

        /** @var array<string, mixed> $payload */
        $payload = $result->toArray();

        return Response::structured($payload);
    }
}
