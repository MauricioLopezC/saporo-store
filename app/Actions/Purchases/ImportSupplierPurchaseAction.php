<?php

namespace App\Actions\Purchases;

use App\Data\Shared\BulkOperationResultData;
use App\Models\Branches\Branch;
use App\Models\Catalog\Product;
use App\Models\Suppliers\Supplier;
use Illuminate\Support\Facades\DB;

class ImportSupplierPurchaseAction
{
    public function __construct(
        private readonly CreatePurchaseAction $createPurchase,
        private readonly ReceivePurchaseAction $receivePurchase,
    ) {}

    /**
     * @param  array<string, mixed>  $payload
     */
    public function handle(array $payload, bool $dryRun = true, ?int $userId = null): BulkOperationResultData
    {
        $headerErrors = [];

        $branchId = $this->parsePositiveInt($payload['branch_id'] ?? null);
        $branch = $branchId !== null ? Branch::query()->find($branchId) : null;
        if ($branch === null) {
            $headerErrors[] = $branchId !== null
                ? "La sucursal #{$branchId} no existe."
                : 'Debe indicar una sucursal válida (branch_id).';
        }

        $supplier = $this->resolveSupplier($payload);
        if ($supplier === null) {
            $supplierId = $this->parsePositiveInt($payload['supplier_id'] ?? null);
            $supplierName = $this->parseNonEmptyString($payload['supplier_name'] ?? null);

            if ($supplierId !== null) {
                $headerErrors[] = "El proveedor #{$supplierId} no existe.";
            } elseif ($supplierName !== null) {
                $headerErrors[] = "No se encontró el proveedor '{$supplierName}'.";
            } else {
                $headerErrors[] = 'Debe indicar supplier_id o supplier_name.';
            }
        }

        $invoiceNumber = $this->parseNonEmptyString($payload['invoice_number'] ?? null);
        $notes = $this->parseNonEmptyString($payload['notes'] ?? null);
        $receiveImmediately = (bool) ($payload['receive_immediately'] ?? false);
        $updateProductCost = (bool) ($payload['update_product_cost'] ?? false);

        $rawItems = $payload['items'] ?? null;
        /** @var array<int, array<string, mixed>> $normalizedItems */
        $normalizedItems = [];

        if (! is_array($rawItems) || $rawItems === []) {
            $headerErrors[] = 'La compra debe incluir al menos un ítem.';
        } else {
            foreach (array_values($rawItems) as $rawItem) {
                if (is_array($rawItem)) {
                    /** @var array<string, mixed> $typedItem */
                    $typedItem = $rawItem;
                    $normalizedItems[] = $typedItem;
                } else {
                    $normalizedItems[] = [];
                }
            }
        }

        [$productsById, $productsBySku, $productsByBarcode] = $this->preloadProducts($normalizedItems);

        $resultItems = [];
        /** @var array<int, array{product_id: int, quantity: float, unit_cost: float}> $preparedItems */
        $preparedItems = [];
        $total = 0.0;
        $itemErrorCount = 0;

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

            $quantity = $this->parseFloat($row['quantity'] ?? null);
            if ($quantity === null || $quantity <= 0) {
                $errors[] = 'La cantidad debe ser un número mayor a 0.';
            }

            $unitCost = $this->parseFloat($row['unit_cost'] ?? null);
            if ($unitCost === null || $unitCost < 0) {
                $errors[] = 'El costo unitario debe ser un número mayor o igual a 0.';
            }

            if ($errors !== []) {
                $itemErrorCount++;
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

            $subtotal = round($quantity * $unitCost, 2);
            $total = round($total + $subtotal, 2);

            $changes = [
                'product_id' => $product->id,
                'product_name' => $product->name,
                'sku' => $product->sku,
                'quantity' => $quantity,
                'unit_cost' => $unitCost,
                'subtotal' => $subtotal,
            ];

            if ($receiveImmediately && $updateProductCost && round((float) $product->cost, 2) !== round($unitCost, 2)) {
                $changes['cost'] = ['from' => (float) $product->cost, 'to' => $unitCost];
            }

            $resultItems[] = [
                'index' => $index,
                'status' => 'create',
                'match_by' => $matchBy,
                'identifier' => $identifier,
                'entity_id' => $product->id,
                'changes' => $changes,
                'errors' => [],
                'warnings' => $warnings,
            ];

            $preparedItems[] = [
                'product_id' => $product->id,
                'quantity' => $quantity,
                'unit_cost' => $unitCost,
            ];
        }

        if ($resultItems === [] && $headerErrors !== []) {
            $itemErrorCount = 1;
            $resultItems[] = [
                'index' => 0,
                'status' => 'error',
                'match_by' => null,
                'identifier' => null,
                'entity_id' => null,
                'changes' => [],
                'errors' => $headerErrors,
                'warnings' => [],
            ];
        }

        $totalErrors = $itemErrorCount + ($resultItems === [] ? 0 : count($headerErrors));
        $hasAnyError = $headerErrors !== [] || $itemErrorCount > 0;

        $meta = [
            'branch_id' => $branch?->id,
            'branch_name' => $branch?->name,
            'supplier_id' => $supplier?->id,
            'supplier_name' => $supplier?->name,
            'invoice_number' => $invoiceNumber,
            'notes' => $notes,
            'receive_immediately' => $receiveImmediately,
            'update_product_cost' => $updateProductCost,
            'items_count' => count($preparedItems),
            'total' => $total,
            'errors' => $headerErrors,
        ];

        if ($dryRun) {
            return new BulkOperationResultData(
                dry_run: true,
                summary: [
                    'total' => count($resultItems),
                    'to_create' => count($preparedItems),
                    'to_update' => 0,
                    'unchanged' => 0,
                    'errors' => $totalErrors,
                ],
                items: $resultItems,
                meta: $meta,
            );
        }

        if ($hasAnyError || $preparedItems === []) {
            $meta['aborted'] = true;

            return new BulkOperationResultData(
                dry_run: false,
                summary: [
                    'total' => count($resultItems),
                    'created' => 0,
                    'updated' => 0,
                    'unchanged' => 0,
                    'errors' => max(1, $totalErrors),
                ],
                items: $resultItems,
                meta: $meta,
            );
        }

        $purchase = DB::transaction(function () use (
            $branch,
            $supplier,
            $invoiceNumber,
            $notes,
            $preparedItems,
            $receiveImmediately,
            $updateProductCost,
            $userId,
        ) {
            $createdPurchase = $this->createPurchase->handle([
                'branch_id' => $branch->id,
                'supplier_id' => $supplier->id,
                'invoice_number' => $invoiceNumber,
                'notes' => $notes,
                'items' => $preparedItems,
            ], $userId);

            if ($receiveImmediately) {
                $createdPurchase = $this->receivePurchase->handle($createdPurchase, [
                    'invoice_number' => $invoiceNumber,
                    'notes' => $notes,
                    'update_product_cost' => $updateProductCost,
                ], $userId);
            }

            return $createdPurchase;
        });

        $meta['aborted'] = false;
        $meta['purchase_id'] = $purchase->id;
        $meta['purchase_number'] = $purchase->purchase_number;
        $meta['status'] = $purchase->status->value;

        return BulkOperationResultData::fromItems(false, $resultItems, $meta);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function __invoke(array $payload, bool $dryRun = true, ?int $userId = null): BulkOperationResultData
    {
        return $this->handle($payload, $dryRun, $userId);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function resolveSupplier(array $payload): ?Supplier
    {
        $supplierId = $this->parsePositiveInt($payload['supplier_id'] ?? null);
        if ($supplierId !== null) {
            return Supplier::query()->find($supplierId);
        }

        $supplierName = $this->parseNonEmptyString($payload['supplier_name'] ?? null);
        if ($supplierName !== null) {
            return Supplier::query()
                ->whereRaw('LOWER(name) = ?', [mb_strtolower($supplierName)])
                ->first();
        }

        return null;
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
