<?php

use App\Actions\Inventory\ApplyStockMovementAction;
use App\Enums\StockMovementReason;
use App\Enums\StockMovementType;
use App\Models\Branches\Branch;
use App\Models\Catalog\Product;
use App\Models\Inventory\ProductStock;
use App\Models\Inventory\StockMovement;
use App\Models\Users\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    $this->user = User::factory()->admin()->create();
    $this->actingAs($this->user);
});

test('index lists stock movements', function () {
    $branch = Branch::factory()->create();
    $product = Product::factory()->create();
    ProductStock::factory()->create(['product_id' => $product->id, 'branch_id' => $branch->id, 'stock' => 10]);

    StockMovement::create([
        'product_id' => $product->id,
        'branch_id' => $branch->id,
        'user_id' => $this->user->id,
        'type' => StockMovementType::In,
        'quantity' => 10,
        'previous_stock' => 0,
        'current_stock' => 10,
        'reason' => 'Stock inicial',
    ]);

    $this->get(route('stock-movements.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('stock-movements/index')
            ->has('movements.data', 1)
            ->has('branches')
            ->has('types')
            ->has('filters')
        );
});

test('guests cannot access stock movements', function () {
    Auth::logout();

    $this->get(route('stock-movements.index'))->assertRedirect(route('login'));
});

test('index filters by type', function () {
    $branch = Branch::factory()->create();
    $product = Product::factory()->create();

    StockMovement::create([
        'product_id' => $product->id,
        'branch_id' => $branch->id,
        'user_id' => $this->user->id,
        'type' => StockMovementType::In,
        'quantity' => 10,
        'previous_stock' => 0,
        'current_stock' => 10,
        'reason' => 'Entrada',
    ]);

    StockMovement::create([
        'product_id' => $product->id,
        'branch_id' => $branch->id,
        'user_id' => $this->user->id,
        'type' => StockMovementType::Out,
        'quantity' => 3,
        'previous_stock' => 10,
        'current_stock' => 7,
        'reason' => 'Salida',
    ]);

    $this->get(route('stock-movements.index', ['type' => 'IN']))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->has('movements.data', 1));
});

test('create page renders', function () {
    $this->get(route('stock-movements.create'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('stock-movements/create')
            ->has('products')
            ->has('branches')
            ->has('types')
        );
});

test('store creates stock in movement and increments product stock', function () {
    $branch = Branch::factory()->create();
    $product = Product::factory()->create();
    ProductStock::factory()->create(['product_id' => $product->id, 'branch_id' => $branch->id, 'stock' => 10]);

    $this->post(route('stock-movements.store'), [
        'product_id' => $product->id,
        'branch_id' => $branch->id,
        'type' => 'IN',
        'reason_code' => StockMovementReason::Purchase->value,
        'quantity' => 15,
        'reason' => 'Compra a proveedor',
    ])->assertRedirect(route('stock-movements.index'));

    expect(ProductStock::first()->stock)->toBe('25.000');
    expect(StockMovement::count())->toBe(1);

    $movement = StockMovement::first();
    expect($movement->type->value)->toBe('IN');
    expect($movement->previous_stock)->toBe('10.000');
    expect($movement->current_stock)->toBe('25.000');
    expect((float) $movement->quantity)->toBe(15.0);
    expect($movement->reason)->toBe('Compra a proveedor');
});

test('store creates positive adjustment and increments stock', function () {
    $branch = Branch::factory()->create();
    $product = Product::factory()->create();
    ProductStock::factory()->create(['product_id' => $product->id, 'branch_id' => $branch->id, 'stock' => 20]);

    $this->post(route('stock-movements.store'), [
        'product_id' => $product->id,
        'branch_id' => $branch->id,
        'type' => 'ADJUSTMENT',
        'reason_code' => StockMovementReason::PhysicalCount->value,
        'quantity' => 5,
        'reason' => 'Conteo físico',
    ])->assertRedirect(route('stock-movements.index'));

    expect(ProductStock::first()->stock)->toBe('25.000');

    $movement = StockMovement::first();
    expect($movement->type->value)->toBe('ADJUSTMENT');
    expect($movement->previous_stock)->toBe('20.000');
    expect($movement->current_stock)->toBe('25.000');
});

test('store creates negative adjustment and decrements stock', function () {
    $branch = Branch::factory()->create();
    $product = Product::factory()->create();
    ProductStock::factory()->create(['product_id' => $product->id, 'branch_id' => $branch->id, 'stock' => 20]);

    $this->post(route('stock-movements.store'), [
        'product_id' => $product->id,
        'branch_id' => $branch->id,
        'type' => 'ADJUSTMENT',
        'reason_code' => StockMovementReason::PhysicalCount->value,
        'quantity' => -8,
        'reason' => 'Merma detectada',
    ])->assertRedirect(route('stock-movements.index'));

    expect(ProductStock::first()->stock)->toBe('12.000');

    $movement = StockMovement::first();
    expect((float) $movement->quantity)->toBe(8.0);
    expect($movement->previous_stock)->toBe('20.000');
    expect($movement->current_stock)->toBe('12.000');
});

test('store validates required fields', function () {
    $this->post(route('stock-movements.store'), [])
        ->assertSessionHasErrors(['product_id', 'branch_id', 'type', 'reason_code', 'quantity']);
});

test('store rejects zero quantity', function () {
    $branch = Branch::factory()->create();
    $product = Product::factory()->create();
    ProductStock::factory()->create(['product_id' => $product->id, 'branch_id' => $branch->id, 'stock' => 10]);

    $this->post(route('stock-movements.store'), [
        'product_id' => $product->id,
        'branch_id' => $branch->id,
        'type' => 'IN',
        'reason_code' => StockMovementReason::Other->value,
        'quantity' => 0,
        'reason' => 'Test',
    ])->assertSessionHasErrors('quantity');
});

test('store rejects negative quantity for In type', function () {
    $branch = Branch::factory()->create();
    $product = Product::factory()->create();
    ProductStock::factory()->create(['product_id' => $product->id, 'branch_id' => $branch->id, 'stock' => 10]);

    $this->post(route('stock-movements.store'), [
        'product_id' => $product->id,
        'branch_id' => $branch->id,
        'type' => 'IN',
        'reason_code' => StockMovementReason::Other->value,
        'quantity' => -5,
        'reason' => 'Test',
    ])->assertSessionHasErrors('quantity');
});

test('store rejects adjustment when no product stock exists for branch', function () {
    $branch = Branch::factory()->create();
    $product = Product::factory()->create();

    $this->post(route('stock-movements.store'), [
        'product_id' => $product->id,
        'branch_id' => $branch->id,
        'type' => 'ADJUSTMENT',
        'reason_code' => StockMovementReason::PhysicalCount->value,
        'quantity' => 5,
        'reason' => 'Test',
    ])->assertSessionHasErrors('quantity');
});

test('store creates manual OUT movement with negative delta and reason_code', function () {
    $branch = Branch::factory()->create();
    $product = Product::factory()->create();
    ProductStock::factory()->create(['product_id' => $product->id, 'branch_id' => $branch->id, 'stock' => 10]);

    $this->post(route('stock-movements.store'), [
        'product_id' => $product->id,
        'branch_id' => $branch->id,
        'type' => 'OUT',
        'reason_code' => StockMovementReason::DamageLoss->value,
        'quantity' => 3,
        'reason' => 'Envase roto',
    ])->assertRedirect(route('stock-movements.index'));

    $movement = StockMovement::query()->firstOrFail();

    expect((float) ProductStock::first()->stock)->toBe(7.0)
        ->and($movement->type)->toBe(StockMovementType::Out)
        ->and($movement->reason_code)->toBe(StockMovementReason::DamageLoss)
        ->and((float) $movement->delta)->toBe(-3.0)
        ->and((float) $movement->quantity)->toBe(3.0)
        ->and((float) $movement->previous_stock)->toBe(10.0)
        ->and((float) $movement->current_stock)->toBe(7.0);
});

test('employee can register IN and OUT movements but receives 403 for ADJUSTMENT', function () {
    $employee = User::factory()->create();
    $branch = Branch::factory()->create();
    $product = Product::factory()->create();
    ProductStock::factory()->create(['product_id' => $product->id, 'branch_id' => $branch->id, 'stock' => 10]);

    $this->actingAs($employee);

    $this->post(route('stock-movements.store'), [
        'product_id' => $product->id,
        'branch_id' => $branch->id,
        'type' => 'OUT',
        'reason_code' => StockMovementReason::DamageLoss->value,
        'quantity' => 2,
    ])->assertRedirect(route('stock-movements.index'));

    $this->post(route('stock-movements.store'), [
        'product_id' => $product->id,
        'branch_id' => $branch->id,
        'type' => 'ADJUSTMENT',
        'reason_code' => StockMovementReason::PhysicalCount->value,
        'quantity' => -1,
    ])->assertForbidden();

    expect((float) ProductStock::first()->stock)->toBe(8.0);
});

test('index keeps showing movements of deleted products', function () {
    $product = Product::factory()->create(['name' => 'Leche Entera']);
    StockMovement::factory()->create(['product_id' => $product->id]);
    $product->delete();

    $this->get(route('stock-movements.index'))
        ->assertInertia(fn ($page) => $page->where('movements.data.0.product.name', 'Leche Entera'));
});

test('apply stock movement rejects out or negative adjustment exceeding available stock without mutating stock', function () {
    $branch = Branch::factory()->create();
    $product = Product::factory()->create();
    ProductStock::factory()->create(['product_id' => $product->id, 'branch_id' => $branch->id, 'stock' => 5]);

    $action = app(ApplyStockMovementAction::class);

    expect(fn () => $action->handle([
        'product_id' => $product->id,
        'branch_id' => $branch->id,
        'type' => StockMovementType::Out,
        'quantity' => 10,
        'reason' => 'Merma excesiva',
    ], $this->user->id))->toThrow(ValidationException::class);

    expect(fn () => $action->handle([
        'product_id' => $product->id,
        'branch_id' => $branch->id,
        'type' => StockMovementType::Adjustment,
        'quantity' => -6,
        'reason' => 'Ajuste negativo excesivo',
    ], $this->user->id))->toThrow(ValidationException::class);

    expect((float) ProductStock::first()->stock)->toBe(5.0)
        ->and(StockMovement::count())->toBe(0);
});

test('apply stock movement auto-creates product stock on IN movement when missing', function () {
    $branch = Branch::factory()->create();
    $product = Product::factory()->create();

    $movement = app(ApplyStockMovementAction::class)->handle([
        'product_id' => $product->id,
        'branch_id' => $branch->id,
        'type' => StockMovementType::In,
        'quantity' => 12.5,
        'reason' => 'Ingreso inicial',
        'reason_code' => StockMovementReason::InitialStock,
    ], $this->user->id);

    $stock = ProductStock::where('product_id', $product->id)->where('branch_id', $branch->id)->first();

    expect($stock)->not->toBeNull()
        ->and((float) $stock->stock)->toBe(12.5)
        ->and((float) $movement->previous_stock)->toBe(0.0)
        ->and((float) $movement->delta)->toBe(12.5)
        ->and((float) $movement->current_stock)->toBe(12.5)
        ->and((float) $movement->quantity)->toBe(12.5)
        ->and($movement->reason_code)->toBe(StockMovementReason::InitialStock);
});
