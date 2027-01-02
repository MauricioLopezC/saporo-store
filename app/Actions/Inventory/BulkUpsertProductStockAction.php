<?php

namespace App\Actions\Inventory;

use App\Data\Shared\BulkOperationResultData;
use App\Enums\StockMovementReason;
use App\Enums\StockMovementType;
use App\Models\Branches\Branch;
use App\Models\Catalog\Product;
use App\Models\Inventory\ProductStock;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

class BulkUpsertProductStockAction
{
    public function __construct(
        private readonly ApplyStockMovementAction $applyStockMovement,
    ) {}

    /**
     * @param  array<int, array<string, mixed>>  $items
     */
    public function handle(
        int $branchId,
        array $items,
        bool $dryRun = true,
        bool $skipInvalid = false,
        ?string $defaultReason = null,
        ?int $userId = null,
    ): BulkOperationResultData {
        $branch = Branch::query()->find($branchId);

        if ($branch === null) {
            $errorMessage = "La sucursal #{$branchId} no existe.";
            $errorItems = [];

            foreach (array_values($items) as $index => $row) {
                [$matchBy, $identifier] = $this->extractIdentifier($row);
                $errorItems[] = [
                    'index' => $index,
                    'status' => 'error',
                    'match_by' => $matchBy,
                    'identifier' => $identifier,
                    'entity_id' => null,
                    'changes' => [],
                    'errors' => [$errorMessage],
                    'warnings' => [],
                ];
            }

            return new BulkOperationResultData(
                dry_run: $dryRun,
                summary: $dryRun
                    ? [
                        'total' => count($errorItems),
                        'to_create' => 0,
                        'to_update' => 0,
                        'unchanged' => 0,
                        'errors' => max(1, count($errorItems)),
                    ]
                    : [
                        'total' => count($errorItems),
                        'created' => 0,
                        'updated' => 0,
                        'unchanged' => 0,
                        'errors' => max(1, count($errorItems)),
                    ],
                items: $errorItems,
                meta: [
                    'branch_id' => $branchId,
                    'errors' => [$errorMessage],
                    'aborted' => ! $dryRun,
                ],
            );
        }

        $normalizedItems = array_values($items);
        $trimmedDefaultReason = $defaultReason !== null && trim($defaultReason) !== ''
            ? trim($defaultReason)
            : null;

        [$productsById, $productsBySku, $productsByBarcode] = $this->preloadProducts($normalizedItems);

        $resolvedProductIds = [];
        foreach ($normalizedItems as $row) {
            $product = $this->resolveProduct($row, $productsById, $productsBySku, $productsByBarcode);
            if ($product !== null) {
                $resolvedProductIds[$product->id] = $product->id;
            }
        }

        /** @var Collection<int, ProductStock> $existingStocks */
        $existingStocks = $resolvedProductIds === []
            ? new Collection
            : ProductStock::query()
                ->where('branch_id', $branch->id)
                ->whereIn('product_id', array_values($resolvedProductIds))
                ->get()
                ->keyBy('product_id');

        $seenProducts = [];
        $resultItems = [];
        /**
         * @var array<int, array{
         *     product_id: int,
         *     exists: bool,
         *     target_stock: float,
         *     delta: float,
         *     min_stock: float,
         *     location: ?string,
         *     reason: ?string,
         *     movement_type: ?StockMovementType,
         *     reason_code: ?StockMovementReason,
         * }> $executableRows
         */
        $executableRows = [];

        foreach ($normalizedItems as $index => $row) {
            $errors = [];
            $warnings = [];

            [$matchBy, $identifier] = $this->extractIdentifier($row);
            $product = null;

            if ($matchBy === null || $identifier === null) {
                $errors[] = 'Debe indicar product_id, sku o barcode para identificar el producto.';
            } else {
                $product = $this->resolveProduct($row, $productsById, $productsBySku, $productsByBarcode);
                if ($product === null) {
                    $errors[] = "No se encontró el producto ({$matchBy}: {$identifier}).";
                }
            }

            if ($product !== null) {
                if (array_key_exists($product->id, $seenProducts)) {
                    $errors[] = "Producto duplicado en el lote (ya procesado en la fila {$seenProducts[$product->id]}).";
                } else {
                    $seenProducts[$product->id] = $index;
                }
            }

            $rawQuantity = array_key_exists('quantity', $row) ? $row['quantity'] : ($row['stock'] ?? null);
            $quantity = $this->parseFloat($rawQuantity);
            if ($quantity === null || $quantity < 0) {
                $errors[] = 'La cantidad debe ser un número mayor o igual a 0.';
            }

            $hasMinStockKey = array_key_exists('min_stock', $row) && $row['min_stock'] !== null && $row['min_stock'] !== '';
            $parsedMinStock = $hasMinStockKey ? $this->parseFloat($row['min_stock']) : null;
            if ($hasMinStockKey && ($parsedMinStock === null || $parsedMinStock < 0)) {
                $errors[] = 'El stock mínimo debe ser un número mayor o igual a 0.';
            }

            $hasLocationKey = array_key_exists('location', $row);
            $parsedLocation = null;
            if ($hasLocationKey) {
                if ($row['location'] !== null && ! is_string($row['location'])) {
                    $errors[] = 'La ubicación debe ser una cadena de texto.';
                } elseif (is_string($row['location'])) {
                    $trimmedLocation = trim($row['location']);
                    $parsedLocation = $trimmedLocation !== '' ? $trimmedLocation : null;
                }
            }

            $rowReason = $this->parseNonEmptyString($row['reason'] ?? null);
            $reason = $rowReason ?? $trimmedDefaultReason;
            if ($reason !== null && mb_strlen($reason) > 255) {
                $errors[] = 'El motivo no puede superar los 255 caracteres.';
            }

            /** @var ProductStock|null $existing */
            $existing = $product !== null ? $existingStocks->get($product->id) : null;
            $previousStock = $existing !== null ? (float) $existing->stock : 0.0;
            $targetStock = $quantity !== null ? round($quantity, 3) : 0.0;
            $delta = round($targetStock - $previousStock, 3);
            $requiresMovement = ($existing === null && $targetStock > 0) || ($existing !== null && $delta !== 0.0);

            if ($errors === [] && $requiresMovement && $reason === null) {
                $errors[] = 'El motivo es obligatorio cuando se inicializa o modifica el stock.';
            }

            if ($errors !== []) {
                $resultItems[] = [
                    'index' => $index,
                    'status' => 'error',
                    'match_by' => $matchBy,
                    'identifier' => $identifier,
                    'entity_id' => $product?->id,
                    'changes' => [],
                    'errors' => $errors,
                    'warnings' => $warnings,
                ];

                continue;
            }

            $resolvedMinStock = $hasMinStockKey && $parsedMinStock !== null
                ? $parsedMinStock
                : ($existing !== null ? (float) $existing->min_stock : 0.0);

            $resolvedLocation = $hasLocationKey
                ? $parsedLocation
                : ($existing?->location);

            $movementType = null;
            $reasonCode = null;
            $movementPreview = null;

            if ($requiresMovement) {
                if ($existing === null) {
                    $movementType = StockMovementType::In;
                    $reasonCode = StockMovementReason::InitialStock;
                } else {
                    $movementType = StockMovementType::Adjustment;
                    $reasonCode = StockMovementReason::PhysicalCount;
                }

                $movementPreview = [
                    'type' => $movementType->value,
                    'delta' => $delta,
                    'previous_stock' => $previousStock,
                    'current_stock' => $targetStock,
                    'reason_code' => $reasonCode->value,
                    'reason' => $reason,
                ];
            }

            if ($existing === null) {
                $status = 'create';
                $changes = [
                    'stock' => $targetStock,
                    'min_stock' => $resolvedMinStock,
                    'location' => $resolvedLocation,
                ];

                if ($movementPreview !== null) {
                    $changes['movement'] = $movementPreview;
                }
            } else {
                $changes = [];
                $existingMinStock = (float) $existing->min_stock;
                $existingLocation = $existing->location;

                if ($delta !== 0.0) {
                    $changes['stock'] = ['from' => $previousStock, 'to' => $targetStock];
                    $changes['movement'] = $movementPreview;
                }

                if (round($existingMinStock, 3) !== round($resolvedMinStock, 3)) {
                    $changes['min_stock'] = ['from' => $existingMinStock, 'to' => $resolvedMinStock];
                }

                if ($existingLocation !== $resolvedLocation) {
                    $changes['location'] = ['from' => $existingLocation, 'to' => $resolvedLocation];
                }

                $status = $changes === [] ? 'unchanged' : 'update';
            }

            $resultItems[] = [
                'index' => $index,
                'status' => $status,
                'match_by' => $matchBy,
                'identifier' => $identifier,
                'entity_id' => $existing?->id,
                'changes' => $changes,
                'errors' => [],
                'warnings' => $warnings,
            ];

            if ($status === 'create' || $status === 'update') {
                $executableRows[$index] = [
                    'product_id' => $product->id,
                    'exists' => $existing !== null,
                    'target_stock' => $targetStock,
                    'delta' => $delta,
                    'min_stock' => $resolvedMinStock,
                    'location' => $resolvedLocation,
                    'reason' => $reason,
                    'movement_type' => $movementType,
                    'reason_code' => $reasonCode,
                ];
            }
        }

        $meta = [
            'branch_id' => $branch->id,
            'branch_name' => $branch->name,
        ];

        if ($dryRun) {
            return BulkOperationResultData::fromItems(true, $resultItems, $meta);
        }

        $errorCount = count(array_filter(
            $resultItems,
            static fn (array $item): bool => $item['status'] === 'error',
        ));

        if ($errorCount > 0 && ! $skipInvalid) {
            $meta['aborted'] = true;

            return new BulkOperationResultData(
                dry_run: false,
                summary: [
                    'total' => count($resultItems),
                    'created' => 0,
                    'updated' => 0,
                    'unchanged' => 0,
                    'errors' => $errorCount,
                ],
                items: $resultItems,
                meta: $meta,
            );
        }

        /** @var array<int, int> $entityIds */
        $entityIds = DB::transaction(function () use ($branch, $executableRows, $userId): array {
            $ids = [];

            foreach ($executableRows as $index => $rowData) {
                $productStock = ProductStock::query()
                    ->where('product_id', $rowData['product_id'])
                    ->where('branch_id', $branch->id)
                    ->lockForUpdate()
                    ->first();

                if ($productStock === null) {
                    $productStock = ProductStock::create([
                        'product_id' => $rowData['product_id'],
                        'branch_id' => $branch->id,
                        'stock' => 0,
                        'min_stock' => $rowData['min_stock'],
                        'location' => $rowData['location'],
                    ]);

                    if ($rowData['target_stock'] > 0) {
                        $this->applyStockMovement->handle([
                            'product_id' => $rowData['product_id'],
                            'branch_id' => $branch->id,
                            'type' => StockMovementType::In,
                            'quantity' => $rowData['target_stock'],
                            'reason' => $rowData['reason'] ?? 'Stock inicial',
                            'reason_code' => StockMovementReason::InitialStock,
                        ], $userId);
                    }
                } else {
                    $productStock->update([
                        'min_stock' => $rowData['min_stock'],
                        'location' => $rowData['location'],
                    ]);

                    $currentStock = (float) $productStock->stock;
                    $delta = round($rowData['target_stock'] - $currentStock, 3);

                    if ($delta !== 0.0) {
                        $this->applyStockMovement->handle([
                            'product_id' => $rowData['product_id'],
                            'branch_id' => $branch->id,
                            'type' => StockMovementType::Adjustment,
                            'quantity' => $delta,
                            'reason' => $rowData['reason'] ?? 'Conteo físico / Inventario',
                            'reason_code' => StockMovementReason::PhysicalCount,
                        ], $userId);
                    }
                }

                $ids[$index] = $productStock->id;
            }

            return $ids;
        });

        $finalItems = array_map(
            static function (array $item) use ($entityIds): array {
                $idx = $item['index'];
                if (array_key_exists($idx, $entityIds)) {
                    $item['entity_id'] = $entityIds[$idx];
                }

                return $item;
            },
            $resultItems,
        );

        $meta['aborted'] = false;

        return BulkOperationResultData::fromItems(false, $finalItems, $meta);
    }

    /**
     * @param  array<int, array<string, mixed>>  $items
     */
    public function __invoke(
        int $branchId,
        array $items,
        bool $dryRun = true,
        bool $skipInvalid = false,
        ?string $defaultReason = null,
        ?int $userId = null,
    ): BulkOperationResultData {
        return $this->handle($branchId, $items, $dryRun, $skipInvalid, $defaultReason, $userId);
    }

    /**
     * @param  array<int, array<string, mixed>>  $items
     * @return array{0: array<int, Product>, 1: array<string, Product>, 2: array<string, Product>}
     */
    private function preloadProducts(array $items): array
    {
        $ids = [];
        $skus = [];
        $barcodes = [];

        foreach ($items as $row) {
            $productId = $this->parsePositiveInt($row['product_id'] ?? null);
            if ($productId !== null) {
                $ids[$productId] = $productId;
            }

            $sku = $this->parseNonEmptyString($row['sku'] ?? null);
            if ($sku !== null) {
                $skus[mb_strtolower($sku)] = mb_strtolower($sku);
            }

            $barcode = $this->parseNonEmptyString($row['barcode'] ?? null);
            if ($barcode !== null) {
                $barcodes[$barcode] = $barcode;
            }
        }

        if ($ids === [] && $skus === [] && $barcodes === []) {
            return [[], [], []];
        }

        $products = Product::query()
            ->where(function ($query) use ($ids, $skus, $barcodes): void {
                if ($ids !== []) {
                    $query->orWhereIn('id', array_values($ids));
                }

                if ($skus !== []) {
                    $query->orWhereIn(DB::raw('LOWER(sku)'), array_values($skus));
                }

                if ($barcodes !== []) {
                    $query->orWhereIn('barcode', array_values($barcodes));
                }
            })
            ->get();

        $byId = [];
        $bySku = [];
        $byBarcode = [];

        foreach ($products as $product) {
            $byId[$product->id] = $product;
            $bySku[mb_strtolower($product->sku)] = $product;
            if ($product->barcode !== null && $product->barcode !== '') {
                $byBarcode[$product->barcode] = $product;
            }
        }

        return [$byId, $bySku, $byBarcode];
    }

    /**
     * @param  array<string, mixed>  $row
     * @param  array<int, Product>  $byId
     * @param  array<string, Product>  $bySku
     * @param  array<string, Product>  $byBarcode
     */
    private function resolveProduct(array $row, array $byId, array $bySku, array $byBarcode): ?Product
    {
        $productId = $this->parsePositiveInt($row['product_id'] ?? null);
        if ($productId !== null) {
            return $byId[$productId] ?? null;
        }

        $sku = $this->parseNonEmptyString($row['sku'] ?? null);
        if ($sku !== null) {
            return $bySku[mb_strtolower($sku)] ?? null;
        }

        $barcode = $this->parseNonEmptyString($row['barcode'] ?? null);
        if ($barcode !== null) {
            return $byBarcode[$barcode] ?? null;
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array{0: ?string, 1: ?string}
     */
    private function extractIdentifier(array $row): array
    {
        if (array_key_exists('product_id', $row) && $row['product_id'] !== null && $row['product_id'] !== '') {
            $productId = $this->parsePositiveInt($row['product_id']);
            if ($productId !== null) {
                return ['product_id', (string) $productId];
            }

            return ['product_id', is_scalar($row['product_id']) ? (string) $row['product_id'] : null];
        }

        $sku = $this->parseNonEmptyString($row['sku'] ?? null);
        if ($sku !== null) {
            return ['sku', $sku];
        }

        $barcode = $this->parseNonEmptyString($row['barcode'] ?? null);
        if ($barcode !== null) {
            return ['barcode', $barcode];
        }

        return [null, null];
    }

    private function parsePositiveInt(mixed $value): ?int
    {
        if (is_int($value)) {
            return $value > 0 ? $value : null;
        }

        if (is_string($value) && ctype_digit(trim($value))) {
            $parsed = (int) trim($value);

            return $parsed > 0 ? $parsed : null;
        }

        return null;
    }

    private function parseNonEmptyString(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $trimmed = trim($value);

        return $trimmed !== '' ? $trimmed : null;
    }

    private function parseFloat(mixed $value): ?float
    {
        if (is_int($value) || is_float($value)) {
            return (float) $value;
        }

        if (is_string($value) && is_numeric(trim($value))) {
            return (float) trim($value);
        }

        return null;
    }
}
