<?php

use App\Actions\Catalog\BulkUpsertProductsAction;
use App\Enums\ProductUnit;
use App\Models\Branches\Branch;
use App\Models\Catalog\Category;
use App\Models\Catalog\PriceChange;
use App\Models\Catalog\Product;
use App\Models\Inventory\ProductStock;
use App\Models\Suppliers\Supplier;
use App\Models\Users\User;
use Illuminate\Support\Facades\Auth;

test('dry run previews creates, updates, and unchanged rows without writing to the database', function () {
    $category = Category::factory()->create(['name' => 'Herramientas']);
    $supplier = Supplier::factory()->create(['name' => 'Proveedor Norte']);
    $branch = Branch::factory()->create();

    $existing = Product::factory()->create([
        'sku' => 'HER-0001',
        'name' => 'Martillo',
        'price' => '100.00',
        'cost' => '60.00',
        'unit' => ProductUnit::Unidad,
        'category_id' => $category->id,
        'supplier_id' => $supplier->id,
        'is_active' => true,
    ]);

    $unchanged = Product::factory()->create([
        'sku' => 'HER-0002',
        'name' => 'Destornillador',
        'price' => '50.00',
        'cost' => '25.00',
        'unit' => ProductUnit::Unidad,
        'category_id' => $category->id,
        'supplier_id' => $supplier->id,
        'is_active' => true,
    ]);

    $result = app(BulkUpsertProductsAction::class)->handle(
        items: [
            [
                'sku' => 'HER-0003',
                'name' => 'Pinza',
                'price' => 80,
                'cost' => 45,
                'unit' => ProductUnit::Unidad->value,
                'category_id' => $category->id,
                'supplier_id' => $supplier->id,
                'initial_stock' => 15,
                'min_stock' => 3,
                'location' => 'A-01',
            ],
            [
                'sku' => 'her-0001',
                'price' => 120,
            ],
            [
                'sku' => 'HER-0002',
                'name' => 'Destornillador',
                'price' => 50,
            ],
        ],
        dryRun: true,
        branchId: $branch->id,
    );

    expect($result->dry_run)->toBeTrue()
        ->and($result->summary)->toBe([
            'total' => 3,
            'to_create' => 1,
            'to_update' => 1,
            'unchanged' => 1,
            'errors' => 0,
        ])
        ->and($result->items[0]['status'])->toBe('create')
        ->and($result->items[1]['status'])->toBe('update')
        ->and($result->items[1]['match_by'])->toBe('sku')
        ->and($result->items[1]['entity_id'])->toBe($existing->id)
        ->and($result->items[1]['changes'])->toHaveKey('price')
        ->and($result->items[2]['status'])->toBe('unchanged')
        ->and($result->items[2]['entity_id'])->toBe($unchanged->id);

    expect(Product::count())->toBe(2)
        ->and(ProductStock::count())->toBe(0)
        ->and(PriceChange::count())->toBe(0)
        ->and((float) $existing->fresh()->price)->toBe(100.0);
});

test('matches products in priority order: sku, barcode, then name only when matchByName is enabled', function () {
    $category = Category::factory()->create();

    $bySku = Product::factory()->create([
        'sku' => 'SKU-AAA',
        'barcode' => '1111111111',
        'name' => 'Producto A',
        'price' => '100.00',
        'category_id' => $category->id,
    ]);

    $byBarcode = Product::factory()->create([
        'sku' => 'SKU-BBB',
        'barcode' => '2222222222',
        'name' => 'Producto B',
        'price' => '200.00',
        'category_id' => $category->id,
    ]);

    $byName = Product::factory()->create([
        'sku' => 'SKU-CCC',
        'barcode' => null,
        'name' => 'Tornillo Autoperforante',
        'price' => '300.00',
        'category_id' => $category->id,
    ]);

    // When matchByName is false, matching by name should create a new product instead
    $withoutNameMatch = app(BulkUpsertProductsAction::class)->handle(
        items: [
            ['sku' => '  sku-aaa  ', 'price' => 110],
            ['barcode' => ' 2222222222 ', 'price' => 210],
            [
                'name' => '  tornillo autoperforante  ',
                'price' => 310,
                'unit' => ProductUnit::Unidad->value,
                'category_id' => $category->id,
            ],
        ],
        dryRun: true,
        matchByName: false,
    );

    expect($withoutNameMatch->items[0]['status'])->toBe('update')
        ->and($withoutNameMatch->items[0]['match_by'])->toBe('sku')
        ->and($withoutNameMatch->items[0]['entity_id'])->toBe($bySku->id)
        ->and($withoutNameMatch->items[1]['status'])->toBe('update')
        ->and($withoutNameMatch->items[1]['match_by'])->toBe('barcode')
        ->and($withoutNameMatch->items[1]['entity_id'])->toBe($byBarcode->id)
        ->and($withoutNameMatch->items[2]['status'])->toBe('create')
        ->and($withoutNameMatch->items[2]['match_by'])->toBeNull();

    // When matchByName is true, exact trimmed case-insensitive name matches existing product
    $withNameMatch = app(BulkUpsertProductsAction::class)->handle(
        items: [
            ['name' => '  TORNILLO AUTOPERFORANTE  ', 'price' => 315],
        ],
        dryRun: true,
        matchByName: true,
    );

    expect($withNameMatch->items[0]['status'])->toBe('update')
        ->and($withNameMatch->items[0]['match_by'])->toBe('name')
        ->and($withNameMatch->items[0]['entity_id'])->toBe($byName->id);
});

test('resolves categories and suppliers by name case-insensitively and reports unique missing names in meta', function () {
    $category = Category::factory()->create(['name' => 'Electricidad']);
    $supplier = Supplier::factory()->create(['name' => 'Distribuidora Sur']);

    $result = app(BulkUpsertProductsAction::class)->handle(
        items: [
            [
                'name' => 'Cable 2.5mm',
                'price' => 150,
                'unit' => ProductUnit::Metro->value,
                'category_name' => '  electricidad  ',
                'supplier_name' => '  DISTRIBUIDORA SUR ',
            ],
            [
                'name' => 'Pintura Latex',
                'price' => 500,
                'unit' => ProductUnit::Litro->value,
                'category_name' => 'Pinturería',
                'supplier_name' => 'Proveedor Inexistente',
            ],
            [
                'name' => 'Rodillo',
                'price' => 250,
                'unit' => ProductUnit::Unidad->value,
                'category_name' => 'pinturería',
                'supplier_name' => 'proveedor inexistente',
            ],
        ],
        dryRun: true,
    );

    expect($result->summary['to_create'])->toBe(1)
        ->and($result->summary['errors'])->toBe(2)
        ->and($result->items[0]['status'])->toBe('create')
        ->and($result->items[0]['changes']['category_id'])->toBe($category->id)
        ->and($result->items[0]['changes']['supplier_id'])->toBe($supplier->id)
        ->and($result->items[1]['status'])->toBe('error')
        ->and($result->items[2]['status'])->toBe('error')
        ->and($result->meta['missing_categories'])->toBe(['Pinturería'])
        ->and($result->meta['missing_suppliers'])->toBe(['Proveedor Inexistente']);
});

test('validates product fields, DB uniqueness, and intra-batch duplicate sku and barcode', function () {
    $category = Category::factory()->create();

    $existingA = Product::factory()->create([
        'sku' => 'EX-001',
        'barcode' => '7790001112223',
        'category_id' => $category->id,
    ]);

    $existingB = Product::factory()->create([
        'sku' => 'EX-002',
        'barcode' => '7790001112224',
        'category_id' => $category->id,
    ]);

    $trashed = Product::factory()->create([
        'sku' => 'TRASH-001',
        'barcode' => '7790001112229',
        'category_id' => $category->id,
    ]);
    $trashed->delete();

    $result = app(BulkUpsertProductsAction::class)->handle(
        items: [
            // Invalid unit and negative price/cost
            [
                'name' => 'Producto Inválido',
                'price' => -10,
                'cost' => -5,
                'unit' => 'tonelada',
                'category_id' => $category->id,
            ],
            // Valid first occurrence of SKU and barcode
            [
                'sku' => 'DUP-01',
                'barcode' => '7799999999991',
                'name' => 'Original',
                'price' => 100,
                'unit' => ProductUnit::Unidad->value,
                'category_id' => $category->id,
            ],
            // Intra-batch duplicate SKU (case-insensitive) and barcode
            [
                'sku' => 'dup-01',
                'barcode' => '7799999999991',
                'name' => 'Duplicado',
                'price' => 120,
                'unit' => ProductUnit::Unidad->value,
                'category_id' => $category->id,
            ],
            // Updating existingA with existingB's barcode collides with DB uniqueness
            [
                'sku' => $existingA->sku,
                'barcode' => $existingB->barcode,
            ],
            // Creating with a soft-deleted product's SKU collides with DB uniqueness
            [
                'sku' => 'TRASH-001',
                'name' => 'Choque SoftDelete',
                'price' => 50,
                'unit' => ProductUnit::Unidad->value,
                'category_id' => $category->id,
            ],
        ],
        dryRun: true,
    );

    expect($result->summary['to_create'])->toBe(1)
        ->and($result->summary['errors'])->toBe(4)
        ->and($result->items[0]['status'])->toBe('error')
        ->and(count($result->items[0]['errors']))->toBeGreaterThanOrEqual(3)
        ->and($result->items[1]['status'])->toBe('create')
        ->and($result->items[2]['status'])->toBe('error')
        ->and(implode(' ', $result->items[2]['errors']))->toContain('SKU duplicado en el lote')
        ->and(implode(' ', $result->items[2]['errors']))->toContain('Código de barras duplicado en el lote')
        ->and($result->items[3]['status'])->toBe('error')
        ->and(implode(' ', $result->items[3]['errors']))->toContain('ya pertenece a otro producto')
        ->and($result->items[4]['status'])->toBe('error')
        ->and(implode(' ', $result->items[4]['errors']))->toContain('ya pertenece a otro producto');
});

test('aborts atomically with zero DB writes when dryRun is false, skipInvalid is false, and any row has errors', function () {
    $category = Category::factory()->create();

    $result = app(BulkUpsertProductsAction::class)->handle(
        items: [
            [
                'name' => 'Producto Válido',
                'price' => 100,
                'unit' => ProductUnit::Unidad->value,
                'category_id' => $category->id,
            ],
            [
                'name' => 'Producto Sin Categoría',
                'price' => 200,
                'unit' => ProductUnit::Unidad->value,
                'category_name' => 'Inexistente',
            ],
        ],
        dryRun: false,
        skipInvalid: false,
    );

    expect($result->dry_run)->toBeFalse()
        ->and($result->hasErrors())->toBeTrue()
        ->and($result->meta['aborted'] ?? false)->toBeTrue()
        ->and(Product::count())->toBe(0);
});

test('commits valid rows and skips invalid ones when skipInvalid is true', function () {
    $category = Category::factory()->create(['name' => 'Ferretería']);

    $result = app(BulkUpsertProductsAction::class)->handle(
        items: [
            [
                'name' => 'Clavo 2 pulgadas',
                'price' => 15.5,
                'unit' => ProductUnit::Kilogramo->value,
                'category_name' => 'Ferretería',
            ],
            [
                'name' => 'Producto Inválido',
                'price' => -1,
                'unit' => ProductUnit::Unidad->value,
                'category_id' => $category->id,
            ],
        ],
        dryRun: false,
        skipInvalid: true,
    );

    expect($result->summary['created'])->toBe(1)
        ->and($result->summary['errors'])->toBe(1)
        ->and($result->meta['aborted'] ?? false)->toBeFalse()
        ->and(Product::count())->toBe(1);

    $created = Product::query()->firstOrFail();
    expect($created->name)->toBe('Clavo 2 pulgadas')
        ->and($created->sku)->toStartWith('FERR-')
        ->and($result->items[0]['entity_id'])->toBe($created->id);
});

test('validates branchId for stock fields and upserts product stock when dryRun is false', function () {
    $category = Category::factory()->create(['name' => 'Plomería']);
    $branch = Branch::factory()->create();

    // Missing branch_id produces row error
    $missingBranch = app(BulkUpsertProductsAction::class)->handle(
        items: [
            [
                'name' => 'Caño PVC',
                'price' => 400,
                'unit' => ProductUnit::Unidad->value,
                'category_id' => $category->id,
                'initial_stock' => 10,
                'min_stock' => 2,
                'location' => 'B-02',
            ],
        ],
        dryRun: true,
        branchId: null,
    );

    expect($missingBranch->items[0]['status'])->toBe('error')
        ->and(implode(' ', $missingBranch->items[0]['errors']))->toContain('branch_id');

    // Non-existent branch_id produces row error
    $invalidBranch = app(BulkUpsertProductsAction::class)->handle(
        items: [
            [
                'name' => 'Caño PVC',
                'price' => 400,
                'unit' => ProductUnit::Unidad->value,
                'category_id' => $category->id,
                'initial_stock' => 10,
            ],
        ],
        dryRun: true,
        branchId: 999999,
    );

    expect($invalidBranch->items[0]['status'])->toBe('error')
        ->and(implode(' ', $invalidBranch->items[0]['errors']))->toContain('no existe');

    // Valid branch_id creates product and upserts stock
    $existing = Product::factory()->create([
        'sku' => 'PLO-0001',
        'name' => 'Codo 90',
        'price' => '50.00',
        'unit' => ProductUnit::Unidad,
        'category_id' => $category->id,
    ]);

    $user = User::factory()->admin()->create();

    $result = app(BulkUpsertProductsAction::class)->handle(
        items: [
            [
                'name' => 'Caño PVC 110',
                'price' => 400,
                'unit' => ProductUnit::Unidad->value,
                'category_id' => $category->id,
                'initial_stock' => 12,
                'min_stock' => 3,
                'location' => 'Pasillo 2',
            ],
            [
                'sku' => 'PLO-0001',
                'initial_stock' => 25,
                'min_stock' => 5,
                'location' => 'Estante C',
            ],
        ],
        dryRun: false,
        branchId: $branch->id,
        userId: $user->id,
    );

    expect($result->summary['created'])->toBe(1)
        ->and($result->summary['updated'])->toBe(1)
        ->and($result->summary['errors'])->toBe(0);

    $createdId = $result->items[0]['entity_id'];
    $createdStock = ProductStock::query()
        ->where('product_id', $createdId)
        ->where('branch_id', $branch->id)
        ->firstOrFail();

    expect((float) $createdStock->stock)->toBe(12.0)
        ->and((float) $createdStock->min_stock)->toBe(3.0)
        ->and($createdStock->location)->toBe('Pasillo 2');

    $updatedStock = ProductStock::query()
        ->where('product_id', $existing->id)
        ->where('branch_id', $branch->id)
        ->firstOrFail();

    expect((float) $updatedStock->stock)->toBe(25.0)
        ->and((float) $updatedStock->min_stock)->toBe(5.0)
        ->and($updatedStock->location)->toBe('Estante C');
});

test('records PriceChange audit trail with explicit userId when updating product price or cost', function () {
    $actor = User::factory()->admin()->create();
    $category = Category::factory()->create();

    $product = Product::factory()->create([
        'sku' => 'AUD-001',
        'name' => 'Taladro',
        'price' => '1000.00',
        'cost' => '600.00',
        'unit' => ProductUnit::Unidad,
        'category_id' => $category->id,
    ]);

    expect(Auth::id())->toBeNull();

    $result = app(BulkUpsertProductsAction::class)->handle(
        items: [
            [
                'sku' => 'AUD-001',
                'price' => 1250.50,
                'cost' => 700.00,
            ],
        ],
        dryRun: false,
        userId: $actor->id,
    );

    expect($result->summary['updated'])->toBe(1)
        ->and($result->summary['errors'])->toBe(0);

    $priceChange = PriceChange::query()->where('product_id', $product->id)->firstOrFail();

    expect($priceChange->user_id)->toBe($actor->id)
        ->and($priceChange->previous_price)->toBe('1000.00')
        ->and($priceChange->new_price)->toBe('1250.50')
        ->and($priceChange->previous_cost)->toBe('600.00')
        ->and($priceChange->new_cost)->toBe('700.00');
});
