<?php

use App\Enums\ProductUnit;
use App\Models\Catalog\Category;
use App\Models\Catalog\PriceChange;
use App\Models\Catalog\Product;
use App\Models\Suppliers\Supplier;
use App\Models\Users\User;
use Illuminate\Support\Facades\Auth;

beforeEach(function () {
    $this->user = User::factory()->admin()->create();
    $this->actingAs($this->user);
});

test('guests cannot access bulk price update endpoints', function () {
    Auth::logout();

    $this->get(route('products.bulk-prices.index'))
        ->assertRedirect(route('login'));

    $this->postJson(route('products.bulk-prices.preview'), [])
        ->assertUnauthorized();

    $this->post(route('products.bulk-prices.store'), [])
        ->assertRedirect(route('login'));
});

test('index renders bulk price update page with active categories and suppliers', function () {
    Category::factory()->create(['name' => 'Activa', 'is_active' => true]);
    Category::factory()->create(['name' => 'Inactiva', 'is_active' => false]);
    Supplier::factory()->create(['name' => 'Proveedor Activo', 'is_active' => true]);
    Supplier::factory()->create(['name' => 'Proveedor Inactivo', 'is_active' => false]);

    $this->get(route('products.bulk-prices.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('products/bulk-prices')
            ->has('categories', 1)
            ->where('categories.0.name', 'Activa')
            ->has('suppliers', 1)
            ->where('suppliers.0.name', 'Proveedor Activo')
        );
});

test('preview filters by supplier, category, and manual product ids and computes increase and decrease', function () {
    $supplierA = Supplier::factory()->create();
    $supplierB = Supplier::factory()->create();
    $categoryA = Category::factory()->create();
    $categoryB = Category::factory()->create();

    $p1 = Product::factory()->create([
        'name' => 'Producto A1',
        'supplier_id' => $supplierA->id,
        'category_id' => $categoryA->id,
        'price' => 100.00,
        'cost' => 60.00,
        'is_active' => true,
    ]);
    $p2 = Product::factory()->create([
        'name' => 'Producto A2',
        'supplier_id' => $supplierA->id,
        'category_id' => $categoryB->id,
        'price' => 200.00,
        'cost' => null,
        'is_active' => true,
    ]);
    Product::factory()->create([
        'name' => 'Producto A3 Inactivo',
        'supplier_id' => $supplierA->id,
        'category_id' => $categoryA->id,
        'price' => 150.00,
        'cost' => 80.00,
        'is_active' => false,
    ]);
    $p3 = Product::factory()->create([
        'name' => 'Producto B1',
        'supplier_id' => $supplierB->id,
        'category_id' => $categoryA->id,
        'price' => 500.00,
        'cost' => 300.00,
        'is_active' => true,
    ]);

    // Filter by supplier (+10% on both)
    $this->postJson(route('products.bulk-prices.preview'), [
        'supplier_id' => $supplierA->id,
        'percentage' => 10,
        'apply_to' => 'both',
        'rounding' => 'none',
    ])
        ->assertOk()
        ->assertJsonPath('summary.count', 2)
        ->assertJsonPath('items.0.product_id', $p1->id)
        ->assertJsonPath('items.0.current_price', '100.00')
        ->assertJsonPath('items.0.new_price', '110.00')
        ->assertJsonPath('items.0.price_diff', '10.00')
        ->assertJsonPath('items.0.current_cost', '60.00')
        ->assertJsonPath('items.0.new_cost', '66.00')
        ->assertJsonPath('items.0.cost_diff', '6.00')
        ->assertJsonPath('items.1.product_id', $p2->id)
        ->assertJsonPath('items.1.new_price', '220.00')
        ->assertJsonPath('items.1.current_cost', null)
        ->assertJsonPath('items.1.new_cost', null)
        ->assertJsonPath('items.1.cost_diff', null);

    // Filter by category (-20% on price only)
    $this->postJson(route('products.bulk-prices.preview'), [
        'category_id' => $categoryA->id,
        'percentage' => -20,
        'apply_to' => 'price',
        'rounding' => 'none',
    ])
        ->assertOk()
        ->assertJsonPath('summary.count', 2)
        ->assertJsonPath('items.0.product_id', $p1->id)
        ->assertJsonPath('items.0.new_price', '80.00')
        ->assertJsonPath('items.0.price_diff', '-20.00')
        ->assertJsonPath('items.0.new_cost', '60.00')
        ->assertJsonPath('items.0.cost_diff', '0.00')
        ->assertJsonPath('items.1.product_id', $p3->id)
        ->assertJsonPath('items.1.new_price', '400.00')
        ->assertJsonPath('items.1.price_diff', '-100.00');

    // Filter by explicit product_ids
    $this->postJson(route('products.bulk-prices.preview'), [
        'product_ids' => [$p3->id],
        'percentage' => 15,
        'apply_to' => 'cost',
        'rounding' => 'none',
    ])
        ->assertOk()
        ->assertJsonPath('summary.count', 1)
        ->assertJsonPath('items.0.product_id', $p3->id)
        ->assertJsonPath('items.0.new_price', '500.00')
        ->assertJsonPath('items.0.price_diff', '0.00')
        ->assertJsonPath('items.0.new_cost', '345.00')
        ->assertJsonPath('items.0.cost_diff', '45.00');
});

test('preview supports all rounding options', function (string $rounding, string $expectedNewPrice) {
    $product = Product::factory()->create([
        'price' => 100.00,
        'cost' => 50.00,
        'is_active' => true,
    ]);

    $this->postJson(route('products.bulk-prices.preview'), [
        'product_ids' => [$product->id],
        'percentage' => 13,
        'apply_to' => 'price',
        'rounding' => $rounding,
    ])
        ->assertOk()
        ->assertJsonPath('items.0.new_price', $expectedNewPrice);
})->with([
    'none' => ['none', '113.00'],
    'nearest_10' => ['nearest_10', '110.00'],
    'nearest_100' => ['nearest_100', '100.00'],
    'ceil_10' => ['ceil_10', '120.00'],
    'ceil_100' => ['ceil_100', '200.00'],
]);

test('store applies bulk update atomically and records price_changes with shared batch_id', function () {
    $supplier = Supplier::factory()->create();
    $otherSupplier = Supplier::factory()->create();

    $p1 = Product::factory()->create([
        'supplier_id' => $supplier->id,
        'price' => 100.00,
        'cost' => 50.00,
        'is_active' => true,
    ]);
    $p2 = Product::factory()->create([
        'supplier_id' => $supplier->id,
        'price' => 250.00,
        'cost' => null,
        'is_active' => true,
    ]);
    $untouched = Product::factory()->create([
        'supplier_id' => $otherSupplier->id,
        'price' => 300.00,
        'cost' => 150.00,
        'is_active' => true,
    ]);

    $this->post(route('products.bulk-prices.store'), [
        'supplier_id' => $supplier->id,
        'percentage' => 20,
        'apply_to' => 'both',
        'rounding' => 'none',
        'reason' => 'Lista proveedor mayo',
    ])
        ->assertRedirect(route('products.bulk-prices.index'))
        ->assertSessionHas('success', 'Se actualizaron 2 productos correctamente.');

    expect((string) $p1->fresh()->price)->toBe('120.00')
        ->and((string) $p1->fresh()->cost)->toBe('60.00')
        ->and((string) $p2->fresh()->price)->toBe('300.00')
        ->and($p2->fresh()->cost)->toBeNull()
        ->and((string) $untouched->fresh()->price)->toBe('300.00')
        ->and((string) $untouched->fresh()->cost)->toBe('150.00');

    $changes = PriceChange::query()->orderBy('product_id')->get();

    expect($changes)->toHaveCount(2)
        ->and($changes[0]->batch_id)->not->toBeNull()
        ->and($changes[0]->batch_id)->toBe($changes[1]->batch_id)
        ->and($changes[0]->user_id)->toBe($this->user->id)
        ->and((string) $changes[0]->previous_price)->toBe('100.00')
        ->and((string) $changes[0]->new_price)->toBe('120.00')
        ->and((string) $changes[0]->previous_cost)->toBe('50.00')
        ->and((string) $changes[0]->new_cost)->toBe('60.00')
        ->and((string) $changes[0]->percentage)->toBe('20.00')
        ->and($changes[0]->reason)->toBe('Lista proveedor mayo')
        ->and($changes[1]->previous_cost)->toBeNull()
        ->and($changes[1]->new_cost)->toBeNull();
});

test('store skips products whose price and cost do not change', function () {
    $productWithoutCost = Product::factory()->create([
        'price' => 100.00,
        'cost' => null,
        'is_active' => true,
    ]);

    $this->post(route('products.bulk-prices.store'), [
        'product_ids' => [$productWithoutCost->id],
        'percentage' => 10,
        'apply_to' => 'cost',
        'rounding' => 'none',
    ])
        ->assertRedirect(route('products.bulk-prices.index'))
        ->assertSessionHas('success', 'No hubo cambios de precio para aplicar.');

    expect(PriceChange::query()->count())->toBe(0);
});

test('preview and store validate target filter, percentage, apply_to, and rounding', function () {
    $product = Product::factory()->create(['is_active' => true]);

    // Missing any target
    $this->postJson(route('products.bulk-prices.preview'), [
        'percentage' => 10,
        'apply_to' => 'price',
        'rounding' => 'none',
    ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['supplier_id']);

    // Percentage zero
    $this->postJson(route('products.bulk-prices.preview'), [
        'product_ids' => [$product->id],
        'percentage' => 0,
        'apply_to' => 'price',
        'rounding' => 'none',
    ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['percentage']);

    // Invalid apply_to and rounding
    $this->postJson(route('products.bulk-prices.preview'), [
        'product_ids' => [$product->id],
        'percentage' => 10,
        'apply_to' => 'invalid',
        'rounding' => 'invalid',
    ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['apply_to', 'rounding']);

    // Store validation
    $this->post(route('products.bulk-prices.store'), [
        'percentage' => 0,
        'apply_to' => 'invalid',
        'rounding' => 'invalid',
    ])
        ->assertSessionHasErrors(['supplier_id', 'percentage', 'apply_to', 'rounding']);
});

test('manual product update records price change only when price or cost changes', function () {
    $category = Category::factory()->create();
    $product = Product::factory()->create([
        'sku' => 'MAN-001',
        'name' => 'Producto Manual',
        'price' => 100.00,
        'cost' => 50.00,
        'unit' => ProductUnit::Unidad->value,
        'category_id' => $category->id,
        'supplier_id' => null,
        'is_active' => true,
    ]);

    // Update name only — no price/cost change
    $this->put(route('products.update', $product), [
        'sku' => $product->sku,
        'name' => 'Producto Renombrado',
        'price' => 100.00,
        'cost' => 50.00,
        'unit' => ProductUnit::Unidad->value,
        'category_id' => $category->id,
        'supplier_id' => null,
        'is_active' => true,
    ])->assertRedirect(route('products.index'));

    expect(PriceChange::query()->count())->toBe(0);

    // Update price and cost — should record a manual PriceChange
    $this->put(route('products.update', $product), [
        'sku' => $product->sku,
        'name' => 'Producto Renombrado',
        'price' => 125.50,
        'cost' => 62.00,
        'unit' => ProductUnit::Unidad->value,
        'category_id' => $category->id,
        'supplier_id' => null,
        'is_active' => true,
    ])->assertRedirect(route('products.index'));

    $change = PriceChange::query()->first();

    expect($change)->not->toBeNull()
        ->and($change->product_id)->toBe($product->id)
        ->and($change->user_id)->toBe($this->user->id)
        ->and((string) $change->previous_price)->toBe('100.00')
        ->and((string) $change->new_price)->toBe('125.50')
        ->and((string) $change->previous_cost)->toBe('50.00')
        ->and((string) $change->new_cost)->toBe('62.00')
        ->and($change->percentage)->toBeNull()
        ->and($change->reason)->toBe('Edición manual')
        ->and($change->batch_id)->toBeNull();
});

test('product show includes recent priceChanges ordered latest first with user relation', function () {
    $product = Product::factory()->create(['price' => 150.00]);

    $older = PriceChange::factory()->create([
        'product_id' => $product->id,
        'user_id' => $this->user->id,
        'previous_price' => 100.00,
        'new_price' => 120.00,
        'reason' => 'Cambio anterior',
        'created_at' => now()->subDay(),
    ]);

    $newer = PriceChange::factory()->create([
        'product_id' => $product->id,
        'user_id' => $this->user->id,
        'previous_price' => 120.00,
        'new_price' => 150.00,
        'reason' => 'Cambio reciente',
        'created_at' => now(),
    ]);

    $this->get(route('products.show', $product))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('products/show')
            ->has('priceChanges', 2)
            ->where('priceChanges.0.id', $newer->id)
            ->where('priceChanges.0.reason', 'Cambio reciente')
            ->where('priceChanges.0.user.name', $this->user->name)
            ->where('priceChanges.1.id', $older->id)
        );
});
