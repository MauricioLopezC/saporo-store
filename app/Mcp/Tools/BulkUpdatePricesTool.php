<?php

namespace App\Mcp\Tools;

use App\Actions\Catalog\ApplyBulkPriceUpdateAction;
use App\Actions\Catalog\PreviewBulkPriceUpdateAction;
use App\Data\Catalog\BulkPricePreviewItemData;
use App\Models\Catalog\Product;
use App\Models\Users\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tool;

#[Name('bulk_update_prices')]
#[Description('Simula (dry_run: true por defecto) o aplica (dry_run: false) una actualización masiva porcentual de precios y/o costos filtrando por categoría, proveedor o IDs de productos.')]
class BulkUpdatePricesTool extends Tool
{
    public function __construct(
        public PreviewBulkPriceUpdateAction $previewBulkPriceUpdate,
        public ApplyBulkPriceUpdateAction $applyBulkPriceUpdate,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'dry_run' => $schema->boolean()
                ->description('Si es true (por defecto), solo previsualiza los cambios sin modificar la base de datos. Usar false solo tras confirmación explícita del usuario.')
                ->default(true),
            'percentage' => $schema->number()
                ->description('Porcentaje de ajuste a aplicar (entre -99 y 1000, distinto de 0). Ej: 15 para +15%, -10 para -10%.')
                ->min(-99)
                ->max(1000)
                ->required(),
            'target' => $schema->string()
                ->enum(['price', 'cost', 'both'])
                ->description('Qué valores actualizar: price (solo precio de venta), cost (solo costo) o both (ambos).')
                ->required(),
            'round_mode' => $schema->string()
                ->enum(['none', 'nearest_10', 'nearest_100', 'ceil_10', 'ceil_100'])
                ->description('Modo de redondeo a aplicar tras calcular el porcentaje.')
                ->default('none'),
            'category_id' => $schema->integer()
                ->description('Filtrar productos por ID de categoría.'),
            'supplier_id' => $schema->integer()
                ->description('Filtrar productos por ID de proveedor.'),
            'product_ids' => $schema->array()
                ->items($schema->integer())
                ->description('Lista de IDs de productos específicos a actualizar (máximo 100).'),
            'reason' => $schema->string()
                ->description('Motivo del ajuste de precios para registrar en el historial de auditoría.'),
        ];
    }

    public function handle(Request $request): Response|ResponseFactory
    {
        $user = $request->user();

        if (! $user instanceof User) {
            return Response::error('Unauthenticated.');
        }

        try {
            Gate::forUser($user)->authorize('bulkUpdatePrices', Product::class);
        } catch (AuthorizationException) {
            return Response::error('No tenés permisos para realizar esta operación.');
        }

        /**
         * @var array{
         *     dry_run?: bool,
         *     percentage: float|int|numeric-string,
         *     target: string,
         *     round_mode?: string,
         *     category_id?: int|numeric-string|null,
         *     supplier_id?: int|numeric-string|null,
         *     product_ids?: array<int, int|numeric-string>|null,
         *     reason?: string|null,
         * } $validated
         */
        $validated = $request->validate([
            'dry_run' => ['sometimes', 'boolean'],
            'percentage' => ['required', 'numeric', 'min:-99', 'max:1000', 'not_in:0'],
            'target' => ['required', 'string', Rule::in(['price', 'cost', 'both'])],
            'round_mode' => ['sometimes', 'string', Rule::in(['none', 'nearest_10', 'nearest_100', 'ceil_10', 'ceil_100'])],
            'category_id' => ['nullable', 'integer', 'exists:categories,id'],
            'supplier_id' => ['nullable', 'integer', 'exists:suppliers,id'],
            'product_ids' => ['nullable', 'array', 'max:100'],
            'product_ids.*' => ['integer', 'exists:products,id'],
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        $percentage = (float) $validated['percentage'];

        if ($percentage === 0.0) {
            return Response::error('El porcentaje debe ser distinto de cero.');
        }

        $productIds = isset($validated['product_ids'])
            ? array_values(array_map(static fn (int|string $id): int => (int) $id, $validated['product_ids']))
            : null;

        $categoryId = isset($validated['category_id']) ? (int) $validated['category_id'] : null;
        $supplierId = isset($validated['supplier_id']) ? (int) $validated['supplier_id'] : null;

        if ($categoryId === null && $supplierId === null && ($productIds === null || $productIds === [])) {
            return Response::error('Seleccioná al menos un proveedor (supplier_id), una categoría (category_id) o productos específicos (product_ids).');
        }

        $dryRun = array_key_exists('dry_run', $validated)
            ? (bool) $validated['dry_run']
            : true;

        $payload = [
            'supplier_id' => $supplierId,
            'category_id' => $categoryId,
            'product_ids' => $productIds,
            'percentage' => $percentage,
            'apply_to' => $validated['target'],
            'rounding' => $validated['round_mode'] ?? 'none',
            'reason' => $validated['reason'] ?? null,
        ];

        if ($dryRun) {
            $previewItems = $this->previewBulkPriceUpdate->handle($payload);

            $toUpdateCount = $previewItems
                ->filter(fn (BulkPricePreviewItemData $item): bool => $item->new_price !== $item->current_price || $item->new_cost !== $item->current_cost)
                ->count();

            return Response::structured([
                'dry_run' => true,
                'summary' => [
                    'matched_count' => $previewItems->count(),
                    'to_update' => $toUpdateCount,
                    'unchanged' => $previewItems->count() - $toUpdateCount,
                ],
                'items' => $previewItems
                    ->map(fn (BulkPricePreviewItemData $item): array => $item->toArray())
                    ->values()
                    ->all(),
            ]);
        }

        $result = $this->applyBulkPriceUpdate->handle($payload, $user->id);

        return Response::structured([
            'dry_run' => false,
            'updated_count' => $result['updated_count'],
            'batch_id' => $result['batch_id'],
        ]);
    }
}
