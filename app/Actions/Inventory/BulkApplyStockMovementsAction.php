<?php

namespace App\Actions\Inventory;

use App\Data\Shared\BulkOperationResultData;
use App\Enums\StockMovementType;
use App\Models\Branches\Branch;
use App\Models\Catalog\Product;
use App\Models\Inventory\ProductStock;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

class BulkApplyStockMovementsAction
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
        ?string $defaultReason = null,
        ?int $userId = null,
        bool $skipInvalid = false,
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

        /** @var array<int, float> $simulatedStocks */
        $simulatedStocks = [];
        foreach ($existingStocks as $productId => $productStock) {
            $simulatedStocks[$productId] = (float) $productStock->stock;
        }

        $resultItems = [];
        /** @var array<int, array{product_id: int, type: string, quantity: float, reason: string}> $executableRows */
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

            $type = $this->parseMovementType($row['type'] ?? null);
            if ($type === null || ! $type->allowsManualCreation()) {
                $errors[] = 'El tipo de movimiento debe ser IN, ADJUSTMENT u OUT.';
                $type = null;
            }

            if ($product !== null && $type !== null && ! $type->isPositive() && ! array_key_exists($product->id, $simulatedStocks)) {
                $errors[] = "No existe registro de stock para el producto en la sucursal #{$branch->id}.";
            }

            $quantity = $this->parseFloat($row['quantity'] ?? null);
            if ($quantity === null || $quantity == 0.0) {
                $errors[] = 'La cantidad debe ser un número distinto de cero.';
            } elseif ($type === StockMovementType::In && $quantity < 0) {
                $errors[] = 'La cantidad para una entrada debe ser positiva.';
            } elseif ($type === StockMovementType::Out && $quantity < 0) {
                $errors[] = 'La cantidad para una salida debe ser positiva.';
            }

            $rowReason = $this->parseNonEmptyString($row['reason'] ?? null);
            $reason = $rowReason ?? $trimmedDefaultReason;
            if ($reason === null) {
                $errors[] = 'El motivo del movimiento es obligatorio.';
            } elseif (mb_strlen($reason) > 255) {
                $errors[] = 'El motivo no puede superar los 255 caracteres.';
            }

            $previousStock = $product !== null ? ($simulatedStocks[$product->id] ?? 0.0) : 0.0;
            $delta = 0.0;
            $currentStock = $previousStock;

            if ($errors === [] && $product !== null && $type !== null && $quantity !== null) {
                $delta = round($type === StockMovementType::Out ? -abs($quantity) : $quantity, 3);
                $currentStock = round($previousStock + $delta, 3);

                if ($currentStock < 0) {
                    $errors[] = "Stock insuficiente. Disponible: {$previousStock}";
                }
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

            $simulatedStocks[$product->id] = $currentStock;
            $actionQuantity = $type === StockMovementType::Adjustment ? $delta : abs($quantity);

            $resultItems[] = [
                'index' => $index,
                'status' => 'create',
                'match_by' => $matchBy,
                'identifier' => $identifier,
                'entity_id' => null,
                'changes' => [
                    'product_id' => $product->id,
                    'type' => $type->value,
                    'quantity' => round(abs($delta), 3),
                    'delta' => $delta,
                    'previous_stock' => $previousStock,
                    'current_stock' => $currentStock,
                    'reason' => $reason,
                ],
                'errors' => [],
                'warnings' => $warnings,
            ];

            $executableRows[$index] = [
                'product_id' => $product->id,
                'type' => $type->value,
                'quantity' => $actionQuantity,
                'reason' => $reason,
            ];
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

        /** @var array<int, int> $movementIds */
        $movementIds = DB::transaction(function () use ($branch, $executableRows, $userId): array {
            $ids = [];

            foreach ($executableRows as $index => $rowData) {
                $movement = $this->applyStockMovement->handle([
                    'product_id' => $rowData['product_id'],
                    'branch_id' => $branch->id,
                    'type' => $rowData['type'],
                    'quantity' => $rowData['quantity'],
                    'reason' => $rowData['reason'],
                ], $userId);

                $ids[$index] = $movement->id;
            }

            return $ids;
        });

        $finalItems = array_map(
            static function (array $item) use ($movementIds): array {
                $idx = $item['index'];
                if (array_key_exists($idx, $movementIds)) {
                    $item['entity_id'] = $movementIds[$idx];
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
        ?string $defaultReason = null,
        ?int $userId = null,
        bool $skipInvalid = false,
    ): BulkOperationResultData {
        return $this->handle($branchId, $items, $dryRun, $defaultReason, $userId, $skipInvalid);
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

    private function parseMovementType(mixed $value): ?StockMovementType
    {
        if ($value === null || $value === '') {
            return StockMovementType::In;
        }

        if ($value instanceof StockMovementType) {
            return $value;
        }

        if (! is_string($value)) {
            return null;
        }

        return StockMovementType::tryFrom(strtoupper(trim($value)));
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
