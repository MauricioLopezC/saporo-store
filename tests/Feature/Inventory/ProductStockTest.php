<?php

use App\Enums\StockMovementReason;
use App\Enums\StockMovementType;
use App\Models\Branches\Branch;
use App\Models\Catalog\Product;
use App\Models\Inventory\ProductStock;
use App\Models\Inventory\StockMovement;
use App\Models\Users\User;
use Illuminate\Support\Facades\Auth;

beforeEach(function () {
    $this->user = User::factory()->admin()->create();
    $this->actingAs($this->user);
});

test('index lists product stock', function () {
    ProductStock::factory()->count(3)->create();

    $this->get(route('product-stock.index'))
        ->assertOk()
        ->assertInertia(
            fn ($page) => $page
                ->component('product-stock/index')
                ->has('stocks.data', 3)
                ->has('branches')
        );
});

test('guests cannot access product stock', function () {
    Auth::logout();

    $this->get(route('product-stock.index'))->assertRedirect(route('login'));
});

test('index filters by product name', function () {
    $product = Product::factory()->create(['name' => 'Leche Entera']);
    ProductStock::factory()->create(['product_id' => $product->id]);
    ProductStock::factory()->count(2)->create();

    $this->get(route('product-stock.index', ['search' => 'leche']))
        ->assertOk()
        ->assertInertia(
            fn ($page) => $page
                ->has('stocks.data', 1)
                ->where('stocks.data.0.product.name', 'Leche Entera')
        );
});

test('index filters by product sku', function () {
    $product = Product::factory()->create(['sku' => 'PROD-001']);
    ProductStock::factory()->create(['product_id' => $product->id]);
    ProductStock::factory()->count(2)->create();

    $this->get(route('product-stock.index', ['search' => 'prod-001']))
        ->assertOk()
        ->assertInertia(
            fn ($page) => $page
                ->has('stocks.data', 1)
        );
});

test('index filters by branch', function () {
    $branch = Branch::factory()->create();
    ProductStock::factory()->count(2)->create(['branch_id' => $branch->id]);
    ProductStock::factory()->count(3)->create();

    $this->get(route('product-stock.index', ['branch_id' => $branch->id]))
        ->assertOk()
        ->assertInertia(
            fn ($page) => $page
                ->has('stocks.data', 2)
        );
});

test('create page renders with products and branches', function () {
    $this->get(route('product-stock.create'))
        ->assertOk()
        ->assertInertia(
            fn ($page) => $page
                ->component('product-stock/create')
                ->has('products')
                ->has('branches')
        );
});

test('store creates a product stock record and initial stock movement', function () {
    $product = Product::factory()->create();
    $branch = Branch::factory()->create();

    $this->post(route('product-stock.store'), [
        'product_id' => $product->id,
        'branch_id' => $branch->id,
        'stock' => 50,
        'min_stock' => 10,
    ])->assertRedirect(route('product-stock.index'));

    $this->assertDatabaseHas('product_stock', [
        'product_id' => $product->id,
        'branch_id' => $branch->id,
        'stock' => 50,
    ]);

    $movement = StockMovement::query()->first();

    expect($movement)->not->toBeNull()
        ->and($movement->type)->toBe(StockMovementType::In)
        ->and($movement->reason_code)->toBe(StockMovementReason::InitialStock)
        ->and((float) $movement->previous_stock)->toBe(0.0)
        ->and((float) $movement->delta)->toBe(50.0)
        ->and((float) $movement->current_stock)->toBe(50.0)
        ->and($movement->user_id)->toBe($this->user->id);
});

test('store rejects duplicate product stock for branch without overwriting existing stock', function () {
    $existing = ProductStock::factory()->create(['stock' => 10]);

    $this->post(route('product-stock.store'), [
        'product_id' => $existing->product_id,
        'branch_id' => $existing->branch_id,
        'stock' => 99,
        'min_stock' => 5,
    ])->assertSessionHasErrors('product_id');

    $this->assertDatabaseHas('product_stock', [
        'id' => $existing->id,
        'stock' => 10,
    ]);
});

test('store validates required fields', function () {
    $this->post(route('product-stock.store'), [])
        ->assertSessionHasErrors(['product_id', 'branch_id', 'stock', 'min_stock']);
});

test('edit page renders', function () {
    $stock = ProductStock::factory()->create();

    $this->get(route('product-stock.edit', $stock))
        ->assertOk()
        ->assertInertia(
            fn ($page) => $page
                ->component('product-stock/edit')
                ->has('stock')
        );
});

test('update modifies only min_stock and location and never overwrites stock', function () {
    $stock = ProductStock::factory()->create(['stock' => 10, 'min_stock' => 5]);

    $this->put(route('product-stock.update', $stock), [
        'stock' => 75,
        'min_stock' => 15,
        'location' => 'Pasillo 2 - Estante B',
    ])->assertRedirect(route('product-stock.index'));

    $this->assertDatabaseHas('product_stock', [
        'id' => $stock->id,
        'stock' => 10,
        'min_stock' => 15,
        'location' => 'Pasillo 2 - Estante B',
    ]);
});

test('store persists location and index filters by location', function () {
    $product = Product::factory()->create();
    $branch = Branch::factory()->create();

    $this->post(route('product-stock.store'), [
        'product_id' => $product->id,
        'branch_id' => $branch->id,
        'stock' => 25,
        'min_stock' => 5,
        'location' => 'Góndola 4 - Nivel 1',
    ])->assertRedirect(route('product-stock.index'));

    ProductStock::factory()->create(['location' => 'Depósito Sur']);

    $this->get(route('product-stock.index', ['search' => 'góndola 4']))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('stocks.data', 1)
            ->where('stocks.data.0.location', 'Góndola 4 - Nivel 1')
        );
});

test('create preselects active user default branch', function () {
    $branch = Branch::factory()->create(['is_active' => true]);
    $this->user->update(['default_branch_id' => $branch->id]);

    $this->get(route('product-stock.create'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('product-stock/create')
            ->where('defaultBranchId', $branch->id)
        );
});

test('index leaves out stock of deleted products and its edit page returns 404', function () {
    $active = ProductStock::factory()->create();
    $deleted = ProductStock::factory()->create();
    $deleted->product->delete();

    $this->get(route('product-stock.index'))
        ->assertInertia(fn ($page) => $page
            ->has('stocks.data', 1)
            ->where('stocks.data.0.id', $active->id)
        );

    $this->get(route('product-stock.edit', $deleted))->assertNotFound();
});
