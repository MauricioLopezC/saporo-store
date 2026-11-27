<?php

use App\Models\Catalog\Category;
use App\Models\Catalog\Product;
use App\Models\Suppliers\Supplier;
use App\Models\Users\User;
use Illuminate\Support\Facades\Auth;

beforeEach(function () {
    $this->user = User::factory()->create();
    $this->actingAs($this->user);
});

test('index lists all products when no search', function () {
    Product::factory()->count(3)->create();

    $this->get(route('products.index'))
        ->assertOk()
        ->assertInertia(
            fn ($page) => $page
                ->component('products/index')
                ->has('products.data', 3)
                ->has('filters')
        );
});

test('index filters products by name', function () {
    Product::factory()->create(['name' => 'Coca Cola']);
    Product::factory()->create(['name' => 'Pepsi']);

    $this->get(route('products.index', ['search' => 'coca']))
        ->assertOk()
        ->assertInertia(
            fn ($page) => $page
                ->component('products/index')
                ->has('products.data', 1)
                ->where('products.data.0.name', 'Coca Cola')
        );
});

test('index filters products by barcode', function () {
    Product::factory()->create(['barcode' => '7501234567890']);
    Product::factory()->create(['barcode' => '1234567890123']);

    $this->get(route('products.index', ['search' => '7501234']))
        ->assertOk()
        ->assertInertia(
            fn ($page) => $page
                ->component('products/index')
                ->has('products.data', 1)
                ->where('products.data.0.barcode', '7501234567890')
        );
});

test('guests cannot access products index', function () {
    Auth::logout();

    $this->get(route('products.index'))->assertRedirect(route('login'));
});

test('index filters products by sku, category, supplier, and active status', function () {
    $catA = Category::factory()->create(['name' => 'Herramientas']);
    $catB = Category::factory()->create(['name' => 'Pinturas']);
    $supA = Supplier::factory()->create(['name' => 'Proveedor A']);
    $supB = Supplier::factory()->create(['name' => 'Proveedor B']);

    $target = Product::factory()->create([
        'sku' => 'HERR-999',
        'name' => 'Martillo Pro',
        'category_id' => $catA->id,
        'supplier_id' => $supA->id,
        'is_active' => true,
    ]);
    Product::factory()->create([
        'sku' => 'HERR-888',
        'name' => 'Martillo Inactivo',
        'category_id' => $catA->id,
        'supplier_id' => $supA->id,
        'is_active' => false,
    ]);
    Product::factory()->create([
        'sku' => 'PINT-111',
        'name' => 'Pintura Blanca',
        'category_id' => $catB->id,
        'supplier_id' => $supB->id,
        'is_active' => true,
    ]);

    $this->get(route('products.index', ['search' => 'HERR-999']))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('products.data', 1)
            ->where('products.data.0.id', $target->id)
        );

    $this->get(route('products.index', ['category_id' => $catA->id, 'is_active' => '0']))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('products.data', 1)
            ->where('products.data.0.sku', 'HERR-888')
        );

    $this->get(route('products.index', [
        'category_id' => $catA->id,
        'supplier_id' => $supA->id,
        'is_active' => '1',
    ]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('products.data', 1)
            ->where('products.data.0.id', $target->id)
        );
});

test('search returns active matching products by name, sku, or barcode with limit 20', function () {
    Product::factory()->create([
        'name' => 'Taladro Industrial',
        'sku' => 'TAL-001',
        'barcode' => '7790001112223',
        'is_active' => true,
    ]);
    Product::factory()->create([
        'name' => 'Taladro Discontinuado',
        'sku' => 'TAL-002',
        'barcode' => '7790001119999',
        'is_active' => false,
    ]);
    $category = Category::factory()->create();
    Product::factory()->count(25)->create([
        'name' => 'Tornillo Genérico',
        'category_id' => $category->id,
        'supplier_id' => null,
        'is_active' => true,
    ]);

    $this->getJson(route('products.search', ['q' => 'TAL-001']))
        ->assertOk()
        ->assertJsonCount(1)
        ->assertJsonPath('0.sku', 'TAL-001');

    $this->getJson(route('products.search', ['q' => '7790001112223']))
        ->assertOk()
        ->assertJsonCount(1)
        ->assertJsonPath('0.barcode', '7790001112223');

    $this->getJson(route('products.search', ['q' => 'Tornillo']))
        ->assertOk()
        ->assertJsonCount(20);

    Auth::logout();
    $this->getJson(route('products.search'))->assertUnauthorized();
});
