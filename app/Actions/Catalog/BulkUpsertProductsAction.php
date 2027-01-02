<?php

namespace App\Actions\Catalog;

use App\Actions\Inventory\ApplyStockMovementAction;
use App\Actions\Inventory\UpsertProductStockAction;
use App\Data\Shared\BulkOperationResultData;
use App\Enums\ProductUnit;
use App\Enums\StockMovementReason;
use App\Enums\StockMovementType;
use App\Models\Branches\Branch;
use App\Models\Catalog\Category;
use App\Models\Catalog\Product;
use App\Models\Inventory\ProductStock;
use App\Models\Suppliers\Supplier;
use Illuminate\Support\Facades\DB;

/**
 * @phpstan-import-type CreateProductInput from CreateProductAction
 * @phpstan-import-type UpdateProductInput from UpdateProductAction
 *
 * @phpstan-type BulkUpsertProductItem array{
 *     sku?: string|null,
 *     barcode?: string|null,
 *     name?: string|null,
 *     description?: string|null,
 *     price?: float|int|numeric-string|null,
 *     cost?: float|int|numeric-string|null,
 *     unit?: string|null,
 *     category_id?: int|numeric-string|null,
 *     category_name?: string|null,
 *     supplier_id?: int|numeric-string|null,
 *     supplier_name?: string|null,
 *     is_active?: bool|int|string|null,
 *     initial_stock?: float|int|numeric-string|null,
 *     min_stock?: float|int|numeric-string|null,
 *     location?: string|null,
 * }
 * @phpstan-type BulkResultItem array{
 *     index: int,
 *     status: 'create'|'update'|'unchanged'|'error',
 *     match_by: ?string,
 *     identifier: ?string,
 *     entity_id?: ?int,
 *     changes: array<string, mixed>,
 *     errors: array<int, string>,
 *     warnings: array<int, string>,
 * }
 * @phpstan-type StockPlan array{
 *     stock: float,
 *     min_stock: float,
 *     location: ?string,
 * }
 * @phpstan-type PlannedRow array{
 *     index: int,
 *     action: 'create'|'update'|'unchanged'|'error',
 *     product: ?Product,
 *     product_changed: bool,
 *     create_payload: ?CreateProductInput,
 *     update_payload: ?UpdateProductInput,
 *     stock_payload: ?StockPlan,
 * }
 */
class BulkUpsertProductsAction
{
    public function __construct(
        private readonly CreateProductAction $createProduct,
        private readonly UpdateProductAction $updateProduct,
        private readonly UpsertProductStockAction $upsertProductStock,
        private readonly ApplyStockMovementAction $applyStockMovement,
    ) {}

    /**
     * @param  array<int, array<string, mixed>>  $items
     */
    public function handle(
        array $items,
        bool $dryRun = true,
        bool $matchByName = false,
        ?int $branchId = null,
        ?int $userId = null,
        bool $skipInvalid = false,
    ): BulkOperationResultData {
        $categoriesById = [];
        $categoriesByName = [];
        foreach (Category::query()->get(['id', 'name']) as $category) {
            $categoriesById[$category->id] = $category;
            $categoriesByName[$this->normalizeKey($category->name)] = $category;
        }

        $suppliersById = [];
        $suppliersByName = [];
        foreach (Supplier::query()->get(['id', 'name']) as $supplier) {
            $suppliersById[$supplier->id] = $supplier;
            $suppliersByName[$this->normalizeKey($supplier->name)] = $supplier;
        }

        $branch = $branchId !== null ? Branch::query()->find($branchId) : null;

        /** @var array<int, ProductStock> $existingStockByProductId */
        $existingStockByProductId = [];
        if ($branch !== null) {
            foreach (ProductStock::query()->where('branch_id', $branch->id)->get() as $stock) {
                $existingStockByProductId[$stock->product_id] = $stock;
            }
        }

        /** @var array<string, Product> $activeProductsBySku */
        $activeProductsBySku = [];
        /** @var array<string, Product> $activeProductsByBarcode */
        $activeProductsByBarcode = [];
        /** @var array<string, Product> $activeProductsByName */
        $activeProductsByName = [];
        /** @var array<string, int> $activeProductNameCounts */
        $activeProductNameCounts = [];
        /** @var array<string, int> $allProductIdsBySku */
        $allProductIdsBySku = [];
        /** @var array<string, int> $allProductIdsByBarcode */
        $allProductIdsByBarcode = [];

        foreach (Product::withTrashed()->get() as $product) {
            $skuKey = $this->normalizeKey($product->sku);
            $allProductIdsBySku[$skuKey] = $product->id;

            if ($product->barcode !== null && trim($product->barcode) !== '') {
                $allProductIdsByBarcode[trim($product->barcode)] = $product->id;
            }

            if ($product->trashed()) {
                continue;
            }

            $activeProductsBySku[$skuKey] = $product;

            if ($product->barcode !== null && trim($product->barcode) !== '') {
                $activeProductsByBarcode[trim($product->barcode)] = $product;
            }

            $nameKey = $this->normalizeKey($product->name);
            $activeProductNameCounts[$nameKey] = ($activeProductNameCounts[$nameKey] ?? 0) + 1;
            $activeProductsByName[$nameKey] = $product;
        }

        /** @var array<string, int> $seenSkus */
        $seenSkus = [];
        /** @var array<string, int> $seenBarcodes */
        $seenBarcodes = [];
        /** @var array<int, int> $seenProductIds */
        $seenProductIds = [];
        /** @var array<string, string> $missingCategories */
        $missingCategories = [];
        /** @var array<string, string> $missingSuppliers */
        $missingSuppliers = [];

        /** @var array<int, BulkResultItem> $results */
        $results = [];
        /** @var array<int, PlannedRow> $plans */
        $plans = [];

        foreach ($items as $index => $item) {
            $errors = [];
            $warnings = [];

            $sku = $this->parseNullableString($item, 'sku', $errors, 'SKU');
            $barcode = $this->parseNullableString($item, 'barcode', $errors, 'código de barras');
            $name = $this->parseNullableString($item, 'name', $errors, 'nombre');
            $description = $this->parseNullableString($item, 'description', $errors, 'descripción');

            $matchedProduct = null;
            $matchBy = null;

            if ($sku !== null && isset($activeProductsBySku[$this->normalizeKey($sku)])) {
                $matchedProduct = $activeProductsBySku[$this->normalizeKey($sku)];
                $matchBy = 'sku';
            } elseif ($barcode !== null && isset($activeProductsByBarcode[$barcode])) {
                $matchedProduct = $activeProductsByBarcode[$barcode];
                $matchBy = 'barcode';
            } elseif ($matchByName && $name !== null) {
                $nameKey = $this->normalizeKey($name);
                $nameCount = $activeProductNameCounts[$nameKey] ?? 0;

                if ($nameCount > 1) {
                    $errors[] = "Existen múltiples productos con el nombre '{$name}'; especificá SKU o código de barras para identificarlo.";
                } elseif ($nameCount === 1 && isset($activeProductsByName[$nameKey])) {
                    $matchedProduct = $activeProductsByName[$nameKey];
                    $matchBy = 'name';
                }
            }

            $identifier = $sku ?? $barcode ?? $name ?? $matchedProduct?->sku;

            // Validate field lengths and uniqueness
            if ($sku !== null) {
                if (mb_strlen($sku) > 50) {
                    $errors[] = 'El SKU no puede superar los 50 caracteres.';
                }

                $skuKey = $this->normalizeKey($sku);
                if (isset($allProductIdsBySku[$skuKey]) && ($matchedProduct === null || $allProductIdsBySku[$skuKey] !== $matchedProduct->id)) {
                    $errors[] = "El SKU '{$sku}' ya pertenece a otro producto.";
                }

                if (isset($seenSkus[$skuKey])) {
                    $errors[] = "SKU duplicado en el lote: '{$sku}' (ya aparece en la fila {$seenSkus[$skuKey]}).";
                } else {
                    $seenSkus[$skuKey] = $index;
                }
            }

            if ($barcode !== null) {
                if (mb_strlen($barcode) > 50) {
                    $errors[] = 'El código de barras no puede superar los 50 caracteres.';
                }

                if (isset($allProductIdsByBarcode[$barcode]) && ($matchedProduct === null || $allProductIdsByBarcode[$barcode] !== $matchedProduct->id)) {
                    $errors[] = "El código de barras '{$barcode}' ya pertenece a otro producto.";
                }

                if (isset($seenBarcodes[$barcode])) {
                    $errors[] = "Código de barras duplicado en el lote: '{$barcode}' (ya aparece en la fila {$seenBarcodes[$barcode]}).";
                } else {
                    $seenBarcodes[$barcode] = $index;
                }
            }

            if ($matchedProduct !== null) {
                if (isset($seenProductIds[$matchedProduct->id])) {
                    $errors[] = "El producto #{$matchedProduct->id} ('{$matchedProduct->sku}') aparece duplicado en el lote (ya fue referenciado en la fila {$seenProductIds[$matchedProduct->id]}).";
                } else {
                    $seenProductIds[$matchedProduct->id] = $index;
                }
            }

            // Resolve name
            $resolvedName = $name;
            if (array_key_exists('name', $item)) {
                if ($resolvedName === null) {
                    $errors[] = 'El nombre es obligatorio.';
                } elseif (mb_strlen($resolvedName) > 200) {
                    $errors[] = 'El nombre no puede superar los 200 caracteres.';
                }
            } elseif ($matchedProduct !== null) {
                $resolvedName = $matchedProduct->name;
            } else {
                $errors[] = 'El nombre es obligatorio.';
            }

            // Resolve price
            $resolvedPrice = null;
            if (array_key_exists('price', $item) && $item['price'] !== null && $item['price'] !== '') {
                $parsedPrice = $this->parseNonNegativeNumber($item['price']);
                if ($parsedPrice === null) {
                    $errors[] = 'El precio debe ser un número mayor o igual a 0.';
                } else {
                    $resolvedPrice = $parsedPrice;
                }
            } elseif (array_key_exists('price', $item)) {
                $errors[] = 'El precio es obligatorio.';
            } elseif ($matchedProduct !== null) {
                $resolvedPrice = (float) $matchedProduct->price;
            } else {
                $errors[] = 'El precio es obligatorio.';
            }

            // Resolve cost
            $resolvedCost = null;
            if (array_key_exists('cost', $item)) {
                if ($item['cost'] !== null && $item['cost'] !== '') {
                    $parsedCost = $this->parseNonNegativeNumber($item['cost']);
                    if ($parsedCost === null) {
                        $errors[] = 'El costo debe ser un número mayor o igual a 0.';
                    } else {
                        $resolvedCost = $parsedCost;
                    }
                }
            } elseif ($matchedProduct !== null) {
                $resolvedCost = $matchedProduct->cost !== null ? (float) $matchedProduct->cost : null;
            }

            // Resolve unit
            $resolvedUnit = null;
            if (array_key_exists('unit', $item) && $item['unit'] !== null && $item['unit'] !== '') {
                if (! is_string($item['unit'])) {
                    $errors[] = 'La unidad debe ser una cadena válida.';
                } else {
                    $unitEnum = ProductUnit::tryFrom(trim($item['unit']));
                    if ($unitEnum === null) {
                        $validUnits = implode(', ', array_map(fn (ProductUnit $u): string => $u->value, ProductUnit::cases()));
                        $errors[] = "Unidad inválida '{$item['unit']}'. Valores permitidos: {$validUnits}.";
                    } else {
                        $resolvedUnit = $unitEnum;
                    }
                }
            } elseif (array_key_exists('unit', $item)) {
                $errors[] = 'La unidad es obligatoria.';
            } elseif ($matchedProduct !== null) {
                $resolvedUnit = $matchedProduct->unit;
            } else {
                $errors[] = 'La unidad es obligatoria.';
            }

            // Resolve category (category_id or category_name)
            $resolvedCategoryId = null;
            $hasCategoryId = array_key_exists('category_id', $item) && $item['category_id'] !== null && $item['category_id'] !== '';
            $categoryName = $this->parseNullableString($item, 'category_name', $errors, 'nombre de categoría');

            if ($hasCategoryId) {
                $parsedCategoryId = $this->parsePositiveInt($item['category_id']);
                if ($parsedCategoryId === null || ! isset($categoriesById[$parsedCategoryId])) {
                    $rawCatId = is_scalar($item['category_id']) ? (string) $item['category_id'] : 'inválido';
                    $errors[] = "La categoría con ID {$rawCatId} no existe.";
                } else {
                    $resolvedCategoryId = $parsedCategoryId;
                }
            } elseif ($categoryName !== null) {
                $catKey = $this->normalizeKey($categoryName);
                if (isset($categoriesByName[$catKey])) {
                    $resolvedCategoryId = $categoriesByName[$catKey]->id;
                } else {
                    $errors[] = "La categoría '{$categoryName}' no existe.";
                    $missingCategories[$catKey] ??= $categoryName;
                }
            } elseif ($matchedProduct !== null && ! array_key_exists('category_id', $item) && ! array_key_exists('category_name', $item)) {
                $resolvedCategoryId = $matchedProduct->category_id;
            } else {
                $errors[] = 'Se requiere category_id o category_name.';
            }

            // Resolve supplier (supplier_id or supplier_name)
            $resolvedSupplierId = null;
            $hasSupplierId = array_key_exists('supplier_id', $item) && $item['supplier_id'] !== null && $item['supplier_id'] !== '';
            $supplierName = $this->parseNullableString($item, 'supplier_name', $errors, 'nombre de proveedor');

            if ($hasSupplierId) {
                $parsedSupplierId = $this->parsePositiveInt($item['supplier_id']);
                if ($parsedSupplierId === null || ! isset($suppliersById[$parsedSupplierId])) {
                    $rawSupId = is_scalar($item['supplier_id']) ? (string) $item['supplier_id'] : 'inválido';
                    $errors[] = "El proveedor con ID {$rawSupId} no existe.";
                } else {
                    $resolvedSupplierId = $parsedSupplierId;
                }
            } elseif ($supplierName !== null) {
                $supKey = $this->normalizeKey($supplierName);
                if (isset($suppliersByName[$supKey])) {
                    $resolvedSupplierId = $suppliersByName[$supKey]->id;
                } else {
                    $errors[] = "El proveedor '{$supplierName}' no existe.";
                    $missingSuppliers[$supKey] ??= $supplierName;
                }
            } elseif ($matchedProduct !== null && ! array_key_exists('supplier_id', $item) && ! array_key_exists('supplier_name', $item)) {
                $resolvedSupplierId = $matchedProduct->supplier_id;
            }

            // Resolve is_active
            $resolvedIsActive = $matchedProduct !== null ? (bool) $matchedProduct->is_active : true;
            if (array_key_exists('is_active', $item) && $item['is_active'] !== null) {
                $parsedBool = $this->parseBoolean($item['is_active']);
                if ($parsedBool === null) {
                    $errors[] = 'El campo is_active debe ser booleano.';
                } else {
                    $resolvedIsActive = $parsedBool;
                }
            }

            // Resolve barcode and description for updates when omitted
            $resolvedBarcode = array_key_exists('barcode', $item)
                ? $barcode
                : $matchedProduct?->barcode;

            $resolvedDescription = array_key_exists('description', $item)
                ? $description
                : $matchedProduct?->description;

            // Resolve optional stock fields
            $hasStockFields = $this->hasStockFields($item);
            $stockPlan = null;

            if ($hasStockFields) {
                if ($branchId === null) {
                    $errors[] = 'Se requiere indicar branch_id para cargar stock inicial.';
                } elseif ($branch === null) {
                    $errors[] = "La sucursal indicada (ID {$branchId}) no existe.";
                } else {
                    $existingStock = $matchedProduct !== null
                        ? ($existingStockByProductId[$matchedProduct->id] ?? null)
                        : null;

                    $resolvedStockQty = $existingStock !== null ? (float) $existingStock->stock : 0.0;
                    if (array_key_exists('initial_stock', $item) && $item['initial_stock'] !== null && $item['initial_stock'] !== '') {
                        $parsedStock = $this->parseStockQuantity($item['initial_stock']);
                        if ($parsedStock === null) {
                            $errors[] = 'El campo initial_stock debe ser un número entre 0 y 999999999 con hasta 3 decimales.';
                        } elseif ($resolvedUnit !== null && ! $resolvedUnit->allowsQuantity($parsedStock)) {
                            $errors[] = $resolvedUnit->wholeQuantityMessage();
                        } else {
                            $resolvedStockQty = $parsedStock;
                        }
                    }

                    $resolvedMinStock = $existingStock !== null ? (float) $existingStock->min_stock : 0.0;
                    if (array_key_exists('min_stock', $item) && $item['min_stock'] !== null && $item['min_stock'] !== '') {
                        $parsedMinStock = $this->parseStockQuantity($item['min_stock']);
                        if ($parsedMinStock === null) {
                            $errors[] = 'El campo min_stock debe ser un número entre 0 y 999999999 con hasta 3 decimales.';
                        } elseif ($resolvedUnit !== null && ! $resolvedUnit->allowsQuantity($parsedMinStock)) {
                            $errors[] = $resolvedUnit->wholeQuantityMessage();
                        } else {
                            $resolvedMinStock = $parsedMinStock;
                        }
                    }

                    $resolvedLocation = $existingStock?->location;
                    if (array_key_exists('location', $item)) {
                        $parsedLocation = $this->parseNullableString($item, 'location', $errors, 'ubicación');
                        if ($parsedLocation !== null && mb_strlen($parsedLocation) > 100) {
                            $errors[] = 'La ubicación no puede superar los 100 caracteres.';
                        } else {
                            $resolvedLocation = $parsedLocation;
                        }
                    }

                    $stockPlan = [
                        'stock' => $resolvedStockQty,
                        'min_stock' => $resolvedMinStock,
                        'location' => $resolvedLocation,
                    ];
                }
            }

            if ($errors !== []) {
                $results[$index] = [
                    'index' => $index,
                    'status' => 'error',
                    'match_by' => $matchBy,
                    'identifier' => $identifier,
                    'entity_id' => $matchedProduct?->id,
                    'changes' => [],
                    'errors' => $errors,
                    'warnings' => $warnings,
                ];
                $plans[$index] = [
                    'index' => $index,
                    'action' => 'error',
                    'product' => $matchedProduct,
                    'product_changed' => false,
                    'create_payload' => null,
                    'update_payload' => null,
                    'stock_payload' => null,
                ];

                continue;
            }

            // At this point all required fields are validated and non-null.
            assert($resolvedName !== null);
            assert($resolvedPrice !== null);
            assert($resolvedUnit !== null);
            assert($resolvedCategoryId !== null);

            if ($matchedProduct === null) {
                /** @var CreateProductInput $createPayload */
                $createPayload = [
                    'sku' => $sku,
                    'barcode' => $resolvedBarcode,
                    'name' => $resolvedName,
                    'description' => $resolvedDescription,
                    'price' => $resolvedPrice,
                    'cost' => $resolvedCost,
                    'unit' => $resolvedUnit->value,
                    'category_id' => $resolvedCategoryId,
                    'supplier_id' => $resolvedSupplierId,
                    'is_active' => $resolvedIsActive,
                ];

                $changes = $createPayload;
                if ($stockPlan !== null) {
                    $changes['initial_stock'] = $stockPlan['stock'];
                    $changes['min_stock'] = $stockPlan['min_stock'];
                    if ($stockPlan['location'] !== null) {
                        $changes['location'] = $stockPlan['location'];
                    }
                }

                $results[$index] = [
                    'index' => $index,
                    'status' => 'create',
                    'match_by' => null,
                    'identifier' => $identifier,
                    'entity_id' => null,
                    'changes' => $changes,
                    'errors' => [],
                    'warnings' => $warnings,
                ];
                $plans[$index] = [
                    'index' => $index,
                    'action' => 'create',
                    'product' => null,
                    'product_changed' => true,
                    'create_payload' => $createPayload,
                    'update_payload' => null,
                    'stock_payload' => $stockPlan,
                ];

                continue;
            }

            $resolvedSku = $sku ?? $matchedProduct->sku;

            /** @var UpdateProductInput $updatePayload */
            $updatePayload = [
                'sku' => $resolvedSku,
                'barcode' => $resolvedBarcode,
                'name' => $resolvedName,
                'description' => $resolvedDescription,
                'price' => $resolvedPrice,
                'cost' => $resolvedCost,
                'unit' => $resolvedUnit->value,
                'category_id' => $resolvedCategoryId,
                'supplier_id' => $resolvedSupplierId,
                'is_active' => $resolvedIsActive,
            ];

            $productChanges = $this->computeProductChanges($matchedProduct, $updatePayload);
            $stockChanges = $stockPlan !== null
                ? $this->computeStockChanges($existingStockByProductId[$matchedProduct->id] ?? null, $stockPlan)
                : [];
            $changes = array_merge($productChanges, $stockChanges);

            $status = $changes === [] ? 'unchanged' : 'update';

            $results[$index] = [
                'index' => $index,
                'status' => $status,
                'match_by' => $matchBy,
                'identifier' => $identifier ?? $matchedProduct->sku,
                'entity_id' => $matchedProduct->id,
                'changes' => $changes,
                'errors' => [],
                'warnings' => $warnings,
            ];
            $plans[$index] = [
                'index' => $index,
                'action' => $status,
                'product' => $matchedProduct,
                'product_changed' => $productChanges !== [],
                'create_payload' => null,
                'update_payload' => $updatePayload,
                'stock_payload' => $stockChanges !== [] ? $stockPlan : null,
            ];
        }

        $meta = [
            'missing_categories' => array_values($missingCategories),
            'missing_suppliers' => array_values($missingSuppliers),
        ];

        $hasErrors = array_any($results, fn (array $row): bool => $row['status'] === 'error');

        if ($dryRun) {
            return BulkOperationResultData::fromItems(true, array_values($results), $meta);
        }

        if ($hasErrors && ! $skipInvalid) {
            $meta['aborted'] = true;

            return BulkOperationResultData::fromItems(false, array_values($results), $meta);
        }

        DB::transaction(function () use ($plans, &$results, $branchId, $userId): void {
            foreach ($plans as $plan) {
                $index = $plan['index'];

                if (! isset($results[$index])) {
                    continue;
                }

                $row = $results[$index];

                if ($plan['action'] === 'create' && $plan['create_payload'] !== null) {
                    $created = $this->createProduct->handle($plan['create_payload']);
                    $row['entity_id'] = $created->id;

                    if ($row['identifier'] === null) {
                        $row['identifier'] = $created->sku;
                    }

                    $results[$index] = $row;

                    if ($plan['stock_payload'] !== null && $branchId !== null) {
                        $this->upsertProductStock->handle([
                            'product_id' => $created->id,
                            'branch_id' => $branchId,
                            'stock' => $plan['stock_payload']['stock'],
                            'min_stock' => $plan['stock_payload']['min_stock'],
                            'location' => $plan['stock_payload']['location'],
                        ], $userId);
                    }
                } elseif ($plan['action'] === 'update' && $plan['product'] !== null) {
                    $product = $plan['product'];

                    if ($plan['product_changed'] && $plan['update_payload'] !== null) {
                        $product = $this->updateProduct->handle(
                            product: $product,
                            data: $plan['update_payload'],
                            userId: $userId,
                            reason: 'Carga masiva',
                        );
                    }

                    $row['entity_id'] = $product->id;
                    $results[$index] = $row;

                    if ($plan['stock_payload'] !== null && $branchId !== null) {
                        $existingStock = ProductStock::query()
                            ->where('product_id', $product->id)
                            ->where('branch_id', $branchId)
                            ->lockForUpdate()
                            ->first();

                        if ($existingStock === null) {
                            $this->upsertProductStock->handle([
                                'product_id' => $product->id,
                                'branch_id' => $branchId,
                                'stock' => $plan['stock_payload']['stock'],
                                'min_stock' => $plan['stock_payload']['min_stock'],
                                'location' => $plan['stock_payload']['location'],
                            ], $userId);
                        } else {
                            $location = $plan['stock_payload']['location'] !== null && trim($plan['stock_payload']['location']) !== ''
                                ? trim($plan['stock_payload']['location'])
                                : null;

                            $existingStock->update([
                                'min_stock' => $plan['stock_payload']['min_stock'],
                                'location' => $location,
                            ]);

                            $delta = round((float) $plan['stock_payload']['stock'] - (float) $existingStock->stock, 3);
                            if ($delta !== 0.0) {
                                $this->applyStockMovement->handle([
                                    'product_id' => $product->id,
                                    'branch_id' => $branchId,
                                    'type' => StockMovementType::Adjustment,
                                    'quantity' => $delta,
                                    'reason' => 'Carga masiva',
                                    'reason_code' => StockMovementReason::PhysicalCount,
                                ], $userId);
                            }
                        }
                    }
                }
            }
        });

        return BulkOperationResultData::fromItems(false, array_values($results), $meta);
    }

    private function normalizeKey(string $value): string
    {
        return mb_strtolower(trim($value));
    }

    /**
     * @param  array<string, mixed>  $item
     * @param  array<int, string>  $errors
     */
    private function parseNullableString(array $item, string $key, array &$errors, string $label): ?string
    {
        if (! array_key_exists($key, $item) || $item[$key] === null) {
            return null;
        }

        if (! is_string($item[$key])) {
            $errors[] = "El campo {$label} debe ser una cadena de texto.";

            return null;
        }

        $trimmed = trim($item[$key]);

        return $trimmed === '' ? null : $trimmed;
    }

    private function parseNonNegativeNumber(mixed $value): ?float
    {
        if (! is_int($value) && ! is_float($value) && ! (is_string($value) && is_numeric(trim($value)))) {
            return null;
        }

        $number = (float) $value;

        if (! is_finite($number) || $number < 0) {
            return null;
        }

        return $number;
    }

    private function parseStockQuantity(mixed $value): ?float
    {
        if (! is_int($value) && ! is_float($value) && ! is_string($value)) {
            return null;
        }

        $number = $this->parseNonNegativeNumber($value);

        if ($number === null || $number > 999999999) {
            return null;
        }

        $raw = is_string($value) ? trim($value) : (string) $value;
        if (str_contains($raw, '.')) {
            $parts = explode('.', $raw, 2);
            if (strlen(rtrim($parts[1], '0')) > 3) {
                return null;
            }
        }

        return $number;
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

    private function parseBoolean(mixed $value): ?bool
    {
        if (is_bool($value)) {
            return $value;
        }

        if (is_int($value)) {
            return match ($value) {
                1 => true,
                0 => false,
                default => null,
            };
        }

        if (is_string($value)) {
            return match (strtolower(trim($value))) {
                '1', 'true' => true,
                '0', 'false' => false,
                default => null,
            };
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $item
     */
    private function hasStockFields(array $item): bool
    {
        $hasInitial = array_key_exists('initial_stock', $item) && $item['initial_stock'] !== null && $item['initial_stock'] !== '';
        $hasMin = array_key_exists('min_stock', $item) && $item['min_stock'] !== null && $item['min_stock'] !== '';
        $hasLocation = array_key_exists('location', $item) && $item['location'] !== null && (is_string($item['location']) ? trim($item['location']) !== '' : true);

        return $hasInitial || $hasMin || $hasLocation;
    }

    /**
     * @param  UpdateProductInput  $payload
     * @return array<string, array{from: mixed, to: mixed}>
     */
    private function computeProductChanges(Product $product, array $payload): array
    {
        $changes = [];

        if (isset($payload['sku']) && $product->sku !== $payload['sku']) {
            $changes['sku'] = ['from' => $product->sku, 'to' => $payload['sku']];
        }

        $newBarcode = $payload['barcode'] ?? null;
        if ($product->barcode !== $newBarcode) {
            $changes['barcode'] = ['from' => $product->barcode, 'to' => $newBarcode];
        }

        if ($product->name !== $payload['name']) {
            $changes['name'] = ['from' => $product->name, 'to' => $payload['name']];
        }

        $newDescription = $payload['description'] ?? null;
        if ($product->description !== $newDescription) {
            $changes['description'] = ['from' => $product->description, 'to' => $newDescription];
        }

        $oldPrice = number_format((float) $product->price, 2, '.', '');
        $newPrice = number_format((float) $payload['price'], 2, '.', '');
        if ($oldPrice !== $newPrice) {
            $changes['price'] = ['from' => $oldPrice, 'to' => $newPrice];
        }

        $oldCost = $product->cost !== null ? number_format((float) $product->cost, 2, '.', '') : null;
        $newCost = isset($payload['cost']) ? number_format((float) $payload['cost'], 2, '.', '') : null;
        if ($oldCost !== $newCost) {
            $changes['cost'] = ['from' => $oldCost, 'to' => $newCost];
        }

        if ($product->unit->value !== $payload['unit']) {
            $changes['unit'] = ['from' => $product->unit->value, 'to' => $payload['unit']];
        }

        if ($product->category_id !== (int) $payload['category_id']) {
            $changes['category_id'] = ['from' => $product->category_id, 'to' => (int) $payload['category_id']];
        }

        $newSupplierId = isset($payload['supplier_id']) ? (int) $payload['supplier_id'] : null;
        if ($product->supplier_id !== $newSupplierId) {
            $changes['supplier_id'] = ['from' => $product->supplier_id, 'to' => $newSupplierId];
        }

        $newIsActive = (bool) ($payload['is_active'] ?? true);
        if ((bool) $product->is_active !== $newIsActive) {
            $changes['is_active'] = ['from' => (bool) $product->is_active, 'to' => $newIsActive];
        }

        return $changes;
    }

    /**
     * @param  StockPlan  $stockPlan
     * @return array<string, array{from: mixed, to: mixed}>
     */
    private function computeStockChanges(?ProductStock $existingStock, array $stockPlan): array
    {
        $changes = [];

        $oldStock = $existingStock !== null ? number_format((float) $existingStock->stock, 3, '.', '') : null;
        $newStock = number_format($stockPlan['stock'], 3, '.', '');
        if ($oldStock !== $newStock) {
            $changes['initial_stock'] = ['from' => $oldStock, 'to' => $newStock];
        }

        $oldMinStock = $existingStock !== null ? number_format((float) $existingStock->min_stock, 3, '.', '') : null;
        $newMinStock = number_format($stockPlan['min_stock'], 3, '.', '');
        if ($oldMinStock !== $newMinStock) {
            $changes['min_stock'] = ['from' => $oldMinStock, 'to' => $newMinStock];
        }

        $oldLocation = $existingStock?->location;
        $newLocation = $stockPlan['location'];
        if ($oldLocation !== $newLocation) {
            $changes['location'] = ['from' => $oldLocation, 'to' => $newLocation];
        }

        return $changes;
    }
}
