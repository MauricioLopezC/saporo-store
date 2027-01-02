<?php

use App\Actions\Inventory\BulkApplyStockMovementsAction;
use App\Actions\Inventory\BulkUpsertProductStockAction;
use App\Actions\Purchases\ImportSupplierPurchaseAction;
use App\Enums\PurchaseStatus;
use App\Enums\StockMovementReason;
use App\Enums\StockMovementType;
use App\Models\Branches\Branch;
use App\Models\Catalog\Product;
use App\Models\Inventory\ProductStock;
use App\Models\Inventory\StockMovement;
use App\Models\Purchases\Purchase;
use App\Models\Suppliers\Supplier;
use App\Models\Users\User;

describe('BulkUpsertProductStockAction', function () {
    test('dry run previews creates, updates, and unchanged rows by product_id, sku, and barcode without writing to database', function () {
        $branch = Branch::factory()->create();
        $productNew = Product::factory()->create(['sku' => 'SKU-NEW-01']);
        $productExisting = Product::factory()->create(['sku' => 'SKU-UPD-02']);
        $productUnchanged = Product::factory()->create(['barcode' => '7790001112223']);

        ProductStock::factory()->create([
            'product_id' => $productExisting->id,
            'branch_id' => $branch->id,
            'stock' => 5,
            'min_stock' => 2,
            'location' => 'A1',
        ]);

        ProductStock::factory()->create([
            'product_id' => $productUnchanged->id,
            'branch_id' => $branch->id,
            'stock' => 10,
            'min_stock' => 3,
            'location' => 'B2',
        ]);

        $action = app(BulkUpsertProductStockAction::class);

        $result = $action->handle($branch->id, [
            ['product_id' => $productNew->id, 'quantity' => 15, 'min_stock' => 5, 'location' => 'C3'],
            ['sku' => 'sku-upd-02', 'quantity' => 12],
            ['barcode' => '7790001112223', 'quantity' => 10, 'min_stock' => 3, 'location' => 'B2'],
        ], dryRun: true, defaultReason: 'Conteo físico inicial');

        expect($result->dry_run)->toBeTrue()
            ->and($result->hasErrors())->toBeFalse()
            ->and($result->summary)->toBe([
                'total' => 3,
                'to_create' => 1,
                'to_update' => 1,
                'unchanged' => 1,
                'errors' => 0,
            ])
            ->and($result->items[0]['status'])->toBe('create')
            ->and($result->items[0]['match_by'])->toBe('product_id')
            ->and($result->items[0]['changes']['movement']['delta'])->toBe(15.0)
            ->and($result->items[0]['changes']['movement']['type'])->toBe('IN')
            ->and($result->items[1]['status'])->toBe('update')
            ->and($result->items[1]['match_by'])->toBe('sku')
            ->and($result->items[1]['changes']['stock'])->toBe(['from' => 5.0, 'to' => 12.0])
            ->and($result->items[1]['changes']['movement']['delta'])->toBe(7.0)
            ->and($result->items[1]['changes']['movement']['type'])->toBe('ADJUSTMENT')
            ->and($result->items[2]['status'])->toBe('unchanged')
            ->and($result->items[2]['match_by'])->toBe('barcode');

        expect(ProductStock::query()->count())->toBe(2)
            ->and(StockMovement::query()->count())->toBe(0)
            ->and((float) ProductStock::query()->where('product_id', $productExisting->id)->value('stock'))->toBe(5.0);
    });

    test('validates missing branch, unknown products, negative values, and duplicate products in batch', function () {
        $branch = Branch::factory()->create();
        $product = Product::factory()->create(['sku' => 'DUP-01']);

        $action = app(BulkUpsertProductStockAction::class);

        $missingBranchResult = $action->handle(999999, [
            ['product_id' => $product->id, 'quantity' => 10],
        ], dryRun: false);

        expect($missingBranchResult->hasErrors())->toBeTrue()
            ->and($missingBranchResult->meta['aborted'])->toBeTrue()
            ->and(ProductStock::query()->count())->toBe(0);

        $validationResult = $action->handle($branch->id, [
            ['product_id' => $product->id, 'quantity' => 10],
            ['sku' => 'DUP-01', 'quantity' => 20],
            ['sku' => 'UNKNOWN-SKU', 'quantity' => 5],
            ['product_id' => $product->id, 'quantity' => -1, 'min_stock' => -2],
        ], dryRun: false, skipInvalid: false, defaultReason: 'Conteo físico');

        expect($validationResult->hasErrors())->toBeTrue()
            ->and($validationResult->meta['aborted'])->toBeTrue()
            ->and($validationResult->summary['created'])->toBe(0)
            ->and($validationResult->summary['errors'])->toBe(3)
            ->and($validationResult->items[1]['status'])->toBe('error')
            ->and($validationResult->items[2]['status'])->toBe('error')
            ->and($validationResult->items[3]['status'])->toBe('error')
            ->and(ProductStock::query()->count())->toBe(0);
    });

    test('persists stock via audited movements when dry_run is false and supports skip_invalid', function () {
        $user = User::factory()->admin()->create();
        $branch = Branch::factory()->create();
        $productA = Product::factory()->create(['sku' => 'PROD-A']);
        $productB = Product::factory()->create(['barcode' => '7799999000011']);

        ProductStock::factory()->create([
            'product_id' => $productB->id,
            'branch_id' => $branch->id,
            'stock' => 4,
            'min_stock' => 2,
            'location' => 'Estante 1',
        ]);

        $action = app(BulkUpsertProductStockAction::class);

        $result = $action->handle(
            branchId: $branch->id,
            items: [
                ['sku' => 'PROD-A', 'quantity' => 25.5, 'min_stock' => 5, 'location' => 'Pasillo 2'],
                ['barcode' => '7799999000011', 'quantity' => 18],
                ['sku' => 'NO-EXISTE', 'quantity' => 3],
            ],
            dryRun: false,
            skipInvalid: true,
            defaultReason: 'Relevamiento de inventario',
            userId: $user->id,
        );

        expect($result->dry_run)->toBeFalse()
            ->and($result->meta['aborted'])->toBeFalse()
            ->and($result->summary)->toBe([
                'total' => 3,
                'created' => 1,
                'updated' => 1,
                'unchanged' => 0,
                'errors' => 1,
            ]);

        $stockA = ProductStock::query()->where('product_id', $productA->id)->where('branch_id', $branch->id)->first();
        $stockB = ProductStock::query()->where('product_id', $productB->id)->where('branch_id', $branch->id)->first();
        $movementA = StockMovement::query()->where('product_id', $productA->id)->first();
        $movementB = StockMovement::query()->where('product_id', $productB->id)->first();

        expect($stockA)->not->toBeNull()
            ->and((float) $stockA->stock)->toBe(25.5)
            ->and((float) $stockA->min_stock)->toBe(5.0)
            ->and($stockA->location)->toBe('Pasillo 2')
            ->and($stockB)->not->toBeNull()
            ->and((float) $stockB->stock)->toBe(18.0)
            ->and((float) $stockB->min_stock)->toBe(2.0)
            ->and($stockB->location)->toBe('Estante 1')
            ->and($movementA)->not->toBeNull()
            ->and($movementA->type)->toBe(StockMovementType::In)
            ->and($movementA->reason_code)->toBe(StockMovementReason::InitialStock)
            ->and((float) $movementA->delta)->toBe(25.5)
            ->and($movementA->user_id)->toBe($user->id)
            ->and($movementB)->not->toBeNull()
            ->and($movementB->type)->toBe(StockMovementType::Adjustment)
            ->and($movementB->reason_code)->toBe(StockMovementReason::PhysicalCount)
            ->and((float) $movementB->previous_stock)->toBe(4.0)
            ->and((float) $movementB->delta)->toBe(14.0)
            ->and((float) $movementB->current_stock)->toBe(18.0)
            ->and($movementB->user_id)->toBe($user->id);
    });
});

describe('BulkApplyStockMovementsAction', function () {
    test('dry run simulates movements without mutating stock or creating movement records', function () {
        $branch = Branch::factory()->create();
        $product = Product::factory()->create(['sku' => 'MOV-01']);

        ProductStock::factory()->create([
            'product_id' => $product->id,
            'branch_id' => $branch->id,
            'stock' => 10,
        ]);

        $action = app(BulkApplyStockMovementsAction::class);

        $result = $action->handle(
            branchId: $branch->id,
            items: [
                ['sku' => 'MOV-01', 'type' => 'in', 'quantity' => 5],
                ['product_id' => $product->id, 'type' => 'adjustment', 'quantity' => -20, 'reason' => 'Recuento físico'],
            ],
            dryRun: true,
            defaultReason: 'Carga inicial',
        );

        expect($result->dry_run)->toBeTrue()
            ->and($result->hasErrors())->toBeTrue()
            ->and($result->summary['to_create'])->toBe(1)
            ->and($result->summary['errors'])->toBe(1)
            ->and($result->items[0]['changes']['previous_stock'])->toBe(10.0)
            ->and($result->items[0]['changes']['current_stock'])->toBe(15.0)
            ->and($result->items[0]['changes']['delta'])->toBe(5.0)
            ->and($result->items[0]['changes']['reason'])->toBe('Carga inicial')
            ->and($result->items[1]['status'])->toBe('error')
            ->and($result->items[1]['errors'][0])->toContain('Stock insuficiente');

        expect(StockMovement::query()->count())->toBe(0)
            ->and((float) ProductStock::query()->where('product_id', $product->id)->value('stock'))->toBe(10.0);
    });

    test('validates missing stock record for non-positive types, invalid type, zero or negative in quantity, and missing reason', function () {
        $branch = Branch::factory()->create();
        $productWithStock = Product::factory()->create(['sku' => 'HAS-STK']);
        $productWithoutStock = Product::factory()->create(['sku' => 'NO-STK']);

        ProductStock::factory()->create([
            'product_id' => $productWithStock->id,
            'branch_id' => $branch->id,
            'stock' => 10,
        ]);

        $action = app(BulkApplyStockMovementsAction::class);

        $result = $action->handle(
            branchId: $branch->id,
            items: [
                ['sku' => 'NO-STK', 'type' => 'out', 'quantity' => 5, 'reason' => 'Salida sin stock'],
                ['sku' => 'HAS-STK', 'type' => 'invalid', 'quantity' => 5, 'reason' => 'Bad type'],
                ['sku' => 'HAS-STK', 'type' => 'in', 'quantity' => -3, 'reason' => 'Negative in'],
                ['sku' => 'HAS-STK', 'type' => 'adjustment', 'quantity' => 0, 'reason' => 'Zero'],
                ['sku' => 'HAS-STK', 'type' => 'in', 'quantity' => 2],
            ],
            dryRun: false,
            defaultReason: null,
        );

        expect($result->hasErrors())->toBeTrue()
            ->and($result->meta['aborted'])->toBeTrue()
            ->and($result->summary['created'])->toBe(0)
            ->and($result->summary['errors'])->toBe(5)
            ->and(StockMovement::query()->count())->toBe(0)
            ->and((float) ProductStock::query()->where('product_id', $productWithStock->id)->value('stock'))->toBe(10.0);
    });

    test('applies stock movements with explicit user_id attribution when dry_run is false', function () {
        $user = User::factory()->admin()->create();
        $branch = Branch::factory()->create();
        $productA = Product::factory()->create(['sku' => 'STK-A']);
        $productB = Product::factory()->create(['barcode' => '7798888777766']);

        ProductStock::factory()->create([
            'product_id' => $productA->id,
            'branch_id' => $branch->id,
            'stock' => 10,
        ]);
        ProductStock::factory()->create([
            'product_id' => $productB->id,
            'branch_id' => $branch->id,
            'stock' => 8,
        ]);

        $action = app(BulkApplyStockMovementsAction::class);

        $result = $action->handle(
            branchId: $branch->id,
            items: [
                ['sku' => 'STK-A', 'type' => 'in', 'quantity' => 6],
                ['barcode' => '7798888777766', 'type' => 'out', 'quantity' => 3, 'reason' => 'Merma'],
            ],
            dryRun: false,
            defaultReason: 'Reposición masiva',
            userId: $user->id,
        );

        expect($result->dry_run)->toBeFalse()
            ->and($result->hasErrors())->toBeFalse()
            ->and($result->meta['aborted'])->toBeFalse()
            ->and($result->summary['created'])->toBe(2);

        $movementA = StockMovement::query()->where('product_id', $productA->id)->first();
        $movementB = StockMovement::query()->where('product_id', $productB->id)->first();

        expect($movementA)->not->toBeNull()
            ->and($movementA->user_id)->toBe($user->id)
            ->and($movementA->type)->toBe(StockMovementType::In)
            ->and((float) $movementA->quantity)->toBe(6.0)
            ->and((float) $movementA->previous_stock)->toBe(10.0)
            ->and((float) $movementA->current_stock)->toBe(16.0)
            ->and($movementA->reason)->toBe('Reposición masiva')
            ->and($movementB)->not->toBeNull()
            ->and($movementB->user_id)->toBe($user->id)
            ->and($movementB->type)->toBe(StockMovementType::Out)
            ->and((float) $movementB->quantity)->toBe(3.0)
            ->and((float) $movementB->previous_stock)->toBe(8.0)
            ->and((float) $movementB->current_stock)->toBe(5.0)
            ->and($movementB->reason)->toBe('Merma');

        expect((float) ProductStock::query()->where('product_id', $productA->id)->value('stock'))->toBe(16.0)
            ->and((float) ProductStock::query()->where('product_id', $productB->id)->value('stock'))->toBe(5.0);
    });
});

describe('ImportSupplierPurchaseAction', function () {
    test('dry run resolves supplier and products, computes subtotals and total, and writes nothing to database', function () {
        $branch = Branch::factory()->create();
        $supplier = Supplier::factory()->create(['name' => 'Distribuidora Norte']);
        $productA = Product::factory()->create(['sku' => 'PUR-A', 'cost' => 100]);
        $productB = Product::factory()->create(['barcode' => '7791234567890', 'cost' => 250]);

        $action = app(ImportSupplierPurchaseAction::class);

        $result = $action->handle([
            'branch_id' => $branch->id,
            'supplier_name' => 'distribuidora norte',
            'notes' => 'Factura 001-000123',
            'receive_immediately' => true,
            'update_product_cost' => true,
            'items' => [
                ['sku' => 'PUR-A', 'quantity' => 4, 'unit_cost' => 120.5],
                ['barcode' => '7791234567890', 'quantity' => 2, 'unit_cost' => 250],
            ],
        ], dryRun: true);

        expect($result->dry_run)->toBeTrue()
            ->and($result->hasErrors())->toBeFalse()
            ->and($result->summary['to_create'])->toBe(2)
            ->and($result->items[0]['changes']['subtotal'])->toBe(482.0)
            ->and($result->items[0]['changes']['cost'])->toBe(['from' => 100.0, 'to' => 120.5])
            ->and($result->items[1]['changes']['subtotal'])->toBe(500.0)
            ->and($result->meta['supplier_id'])->toBe($supplier->id)
            ->and($result->meta['branch_id'])->toBe($branch->id)
            ->and($result->meta['total'])->toBe(982.0);

        expect(Purchase::query()->count())->toBe(0)
            ->and(ProductStock::query()->count())->toBe(0)
            ->and(StockMovement::query()->count())->toBe(0);
    });

    test('aborts atomically without database writes when validation errors exist', function () {
        $branch = Branch::factory()->create();
        $supplier = Supplier::factory()->create();
        $product = Product::factory()->create(['sku' => 'VAL-01']);

        $action = app(ImportSupplierPurchaseAction::class);

        $result = $action->handle([
            'branch_id' => $branch->id,
            'supplier_id' => $supplier->id,
            'items' => [
                ['sku' => 'VAL-01', 'quantity' => 3, 'unit_cost' => 50],
                ['sku' => 'NO-SUCH-SKU', 'quantity' => 0, 'unit_cost' => -10],
            ],
        ], dryRun: false);

        expect($result->hasErrors())->toBeTrue()
            ->and($result->meta['aborted'])->toBeTrue()
            ->and($result->summary['created'])->toBe(0)
            ->and($result->items[1]['status'])->toBe('error')
            ->and(Purchase::query()->count())->toBe(0);
    });

    test('creates a draft purchase without modifying stock when receive_immediately is false', function () {
        $user = User::factory()->admin()->create();
        $branch = Branch::factory()->create();
        $supplier = Supplier::factory()->create();
        $product = Product::factory()->create(['sku' => 'DRF-01', 'cost' => 80]);

        $action = app(ImportSupplierPurchaseAction::class);

        $result = $action->handle([
            'branch_id' => $branch->id,
            'supplier_id' => $supplier->id,
            'notes' => 'Pedido borrador',
            'receive_immediately' => false,
            'items' => [
                ['product_id' => $product->id, 'quantity' => 10, 'unit_cost' => 95],
            ],
        ], dryRun: false, userId: $user->id);

        expect($result->dry_run)->toBeFalse()
            ->and($result->hasErrors())->toBeFalse()
            ->and($result->meta['aborted'])->toBeFalse()
            ->and($result->meta['purchase_id'])->toBeInt()
            ->and($result->meta['purchase_number'])->toBeString()
            ->and($result->meta['status'])->toBe(PurchaseStatus::Draft->value);

        $purchase = Purchase::query()->with('items')->find($result->meta['purchase_id']);

        expect($purchase)->not->toBeNull()
            ->and($purchase->user_id)->toBe($user->id)
            ->and($purchase->status)->toBe(PurchaseStatus::Draft)
            ->and((float) $purchase->total)->toBe(950.0)
            ->and($purchase->items)->toHaveCount(1)
            ->and(ProductStock::query()->count())->toBe(0)
            ->and(StockMovement::query()->count())->toBe(0)
            ->and((float) $product->fresh()->cost)->toBe(80.0);
    });

    test('creates and receives purchase immediately, updating stock, movements with user_id, and product cost', function () {
        $user = User::factory()->admin()->create();
        $branch = Branch::factory()->create();
        $supplier = Supplier::factory()->create(['name' => 'Ferretería Mayorista']);
        $productExisting = Product::factory()->create(['sku' => 'RCV-01', 'cost' => 100]);
        $productNewStock = Product::factory()->create(['barcode' => '7795555444433', 'cost' => 200]);

        ProductStock::factory()->create([
            'product_id' => $productExisting->id,
            'branch_id' => $branch->id,
            'stock' => 5,
        ]);

        $action = app(ImportSupplierPurchaseAction::class);

        $result = $action->handle([
            'branch_id' => $branch->id,
            'supplier_name' => 'Ferretería Mayorista',
            'notes' => 'Remito 555',
            'receive_immediately' => true,
            'update_product_cost' => true,
            'items' => [
                ['sku' => 'RCV-01', 'quantity' => 7, 'unit_cost' => 115],
                ['barcode' => '7795555444433', 'quantity' => 3, 'unit_cost' => 225],
            ],
        ], dryRun: false, userId: $user->id);

        expect($result->dry_run)->toBeFalse()
            ->and($result->hasErrors())->toBeFalse()
            ->and($result->meta['aborted'])->toBeFalse()
            ->and($result->meta['status'])->toBe(PurchaseStatus::Received->value)
            ->and($result->meta['total'])->toBe(1480.0);

        $purchase = Purchase::query()->find($result->meta['purchase_id']);

        expect($purchase)->not->toBeNull()
            ->and($purchase->user_id)->toBe($user->id)
            ->and($purchase->status)->toBe(PurchaseStatus::Received)
            ->and($purchase->received_at)->not->toBeNull();

        expect((float) ProductStock::query()->where('product_id', $productExisting->id)->where('branch_id', $branch->id)->value('stock'))->toBe(12.0)
            ->and((float) ProductStock::query()->where('product_id', $productNewStock->id)->where('branch_id', $branch->id)->value('stock'))->toBe(3.0);

        expect((float) $productExisting->fresh()->cost)->toBe(115.0)
            ->and((float) $productNewStock->fresh()->cost)->toBe(225.0);

        $movements = StockMovement::query()->where('reference_id', $purchase->id)->get();
        expect($movements)->toHaveCount(2)
            ->and($movements->every(fn (StockMovement $m): bool => $m->user_id === $user->id && $m->type === StockMovementType::In))->toBeTrue();
    });
});
