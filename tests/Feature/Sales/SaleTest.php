<?php

use App\Actions\Inventory\ProcessSaleStockOutAction;
use App\Actions\Sales\CreateSaleAction;
use App\Actions\Sales\DeleteSaleAction;
use App\Actions\Sales\UpdateSaleAction;
use App\Enums\CashMovementType;
use App\Enums\PaymentMethod;
use App\Enums\SaleStatus;
use App\Enums\StockMovementReason;
use App\Enums\StockMovementType;
use App\Models\Branches\Branch;
use App\Models\CashRegister\CashMovement;
use App\Models\CashRegister\CashRegister;
use App\Models\Catalog\Product;
use App\Models\Inventory\ProductStock;
use App\Models\Inventory\StockMovement;
use App\Models\Sales\Sale;
use App\Models\Sales\SaleItem;
use App\Models\Sales\SalePayment;
use App\Models\Users\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    $this->user = User::factory()->admin()->create();
    $this->actingAs($this->user);
});

test('index lists sales', function () {
    Sale::factory()->count(3)->create();

    $this->get(route('sales.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('sales/index')
            ->has('sales.data', 3)
            ->has('statuses')
            ->has('branches')
        );
});

test('guests cannot access sales', function () {
    Auth::logout();

    $this->get(route('sales.index'))->assertRedirect(route('login'));
});

test('index filters by status', function () {
    Sale::factory()->pending()->count(2)->create();
    Sale::factory()->count(3)->create(); // completed

    $this->get(route('sales.index', ['status' => 'PENDING']))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->has('sales.data', 2));
});

test('create page renders with branches without full products and customers lists', function () {
    $this->get(route('sales.create'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('sales/create')
            ->has('branches')
            ->has('paymentMethods', count(PaymentMethod::cases()))
            ->missing('products')
            ->missing('customers')
        );
});

test('store creates a pending sale with items', function () {
    $branch = Branch::factory()->create();
    $product = Product::factory()->create(['price' => 100]);

    $this->post(route('sales.store'), [
        'branch_id' => $branch->id,
        'customer_id' => null,
        'status' => 'PENDING',
        'discount' => 0,
        'tax' => 0,
        'notes' => null,
        'items' => [
            ['product_id' => $product->id, 'quantity' => 2, 'unit_price' => 100, 'discount' => 0],
        ],
    ])->assertRedirect();

    $sale = Sale::first();
    expect($sale->status)->toBe(SaleStatus::Pending);
    expect($sale->subtotal)->toBe('200.00');
    expect($sale->total)->toBe('200.00');
    expect($sale->items)->toHaveCount(1);
    expect($sale->sale_number)->toStartWith('VTA-');
});

test('store completed sale decrements product stock', function () {
    $branch = Branch::factory()->create();
    CashRegister::factory()->create(['branch_id' => $branch->id]);
    $product = Product::factory()->create(['price' => 50]);
    ProductStock::factory()->create(['product_id' => $product->id, 'branch_id' => $branch->id, 'stock' => 20]);

    $this->post(route('sales.store'), [
        'branch_id' => $branch->id,
        'customer_id' => null,
        'status' => 'COMPLETED',
        'discount' => 0,
        'tax' => 0,
        'notes' => null,
        'items' => [
            ['product_id' => $product->id, 'quantity' => 5, 'unit_price' => 50, 'discount' => 0],
        ],
        'payments' => [
            ['payment_method' => 'CASH', 'amount' => 250, 'amount_tendered' => 300, 'reference' => null],
        ],
    ])->assertRedirect();

    expect(ProductStock::first()->stock)->toBe('15.000');
    expect(StockMovement::count())->toBe(1);
    expect(SalePayment::count())->toBe(1);
});

test('store completed sale creates stock movement', function () {
    $branch = Branch::factory()->create();
    CashRegister::factory()->create(['branch_id' => $branch->id]);
    $product = Product::factory()->create();
    ProductStock::factory()->create(['product_id' => $product->id, 'branch_id' => $branch->id, 'stock' => 10]);

    $this->post(route('sales.store'), [
        'branch_id' => $branch->id,
        'customer_id' => null,
        'status' => 'COMPLETED',
        'discount' => 0,
        'tax' => 0,
        'notes' => null,
        'items' => [
            ['product_id' => $product->id, 'quantity' => 3, 'unit_price' => 10, 'discount' => 0],
        ],
        'payments' => [
            ['payment_method' => 'CASH', 'amount' => 30],
        ],
    ]);

    $movement = StockMovement::first();
    expect($movement->previous_stock)->toBe('10.000');
    expect($movement->current_stock)->toBe('7.000');
    expect($movement->type->value)->toBe('OUT');
});

test('store validates required fields', function () {
    $this->post(route('sales.store'), [])
        ->assertSessionHasErrors(['branch_id', 'status', 'items']);
});

test('show renders sale with items', function () {
    $sale = Sale::factory()->create();

    $this->get(route('sales.show', $sale))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('sales/show')
            ->has('sale')
        );
});

test('edit page renders', function () {
    $sale = Sale::factory()->create();

    $this->get(route('sales.edit', $sale))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('sales/edit')
            ->has('statuses')
            ->has('paymentMethods', count(PaymentMethod::cases()))
        );
});

test('update changes sale status and notes', function () {
    $sale = Sale::factory()->pending()->create();

    $this->put(route('sales.update', $sale), [
        'status' => 'CANCELLED',
        'discount' => 0,
        'tax' => 0,
        'notes' => 'Cancelada por el cliente',
    ])->assertRedirect(route('sales.show', $sale));

    expect($sale->fresh()->status)->toBe(SaleStatus::Cancelled);
    expect($sale->fresh()->notes)->toBe('Cancelada por el cliente');
});

test('update pending to completed triggers stock out', function () {
    $branch = Branch::factory()->create();
    CashRegister::factory()->create(['branch_id' => $branch->id]);
    $product = Product::factory()->create();
    ProductStock::factory()->create(['product_id' => $product->id, 'branch_id' => $branch->id, 'stock' => 10]);

    $sale = Sale::factory()->pending()->create([
        'branch_id' => $branch->id,
        'subtotal' => 40,
        'discount' => 0,
        'tax' => 0,
        'total' => 40,
    ]);
    $sale->items()->create([
        'product_id' => $product->id,
        'quantity' => 4,
        'unit_price' => 10,
        'discount' => 0,
        'subtotal' => 40,
    ]);

    $this->put(route('sales.update', $sale), [
        'status' => 'COMPLETED',
        'discount' => 0,
        'tax' => 0,
        'notes' => null,
        'payments' => [
            ['payment_method' => 'DEBIT_CARD', 'amount' => 40, 'reference' => 'CUP-123'],
        ],
    ])->assertRedirect(route('sales.show', $sale));

    expect(ProductStock::first()->stock)->toBe('6.000');
    expect(StockMovement::count())->toBe(1);
    expect($sale->fresh()->payments)->toHaveCount(1);
    expect($sale->fresh()->payments->first()->payment_method)->toBe(PaymentMethod::DebitCard);
});

test('destroy soft deletes a pending sale', function () {
    $sale = Sale::factory()->pending()->create();

    $this->delete(route('sales.destroy', $sale))
        ->assertRedirect(route('sales.index'));

    $this->assertSoftDeleted($sale);
});

test('destroy rejects completed and cancelled sales even for admins', function () {
    $completedSale = Sale::factory()->create(['status' => SaleStatus::Completed]);
    $cancelledSale = Sale::factory()->cancelled()->create();

    $this->delete(route('sales.destroy', $completedSale))->assertForbidden();
    $this->delete(route('sales.destroy', $cancelledSale))->assertForbidden();

    expect($completedSale->fresh()->trashed())->toBeFalse()
        ->and($cancelledSale->fresh()->trashed())->toBeFalse();

    expect(fn () => app(DeleteSaleAction::class)->handle($completedSale, $this->user->id))
        ->toThrow(ValidationException::class, 'No se puede eliminar una venta completada o anulada. Utilizá la anulación.');

    expect(fn () => app(DeleteSaleAction::class)->handle($cancelledSale, $this->user->id))
        ->toThrow(ValidationException::class, 'No se puede eliminar una venta completada o anulada. Utilizá la anulación.');
});

test('destroy pending sale does not create stock movement', function () {
    $sale = Sale::factory()->pending()->create();

    $this->delete(route('sales.destroy', $sale))
        ->assertRedirect(route('sales.index'));

    $this->assertSoftDeleted($sale);
    expect(StockMovement::count())->toBe(0);
});

test('store rejects completed sale when stock is insufficient', function () {
    $branch = Branch::factory()->create();
    CashRegister::factory()->create(['branch_id' => $branch->id]);
    $product = Product::factory()->create(['price' => 50]);
    ProductStock::factory()->create(['product_id' => $product->id, 'branch_id' => $branch->id, 'stock' => 3]);

    $this->post(route('sales.store'), [
        'branch_id' => $branch->id,
        'customer_id' => null,
        'status' => 'COMPLETED',
        'discount' => 0,
        'tax' => 0,
        'notes' => null,
        'items' => [
            ['product_id' => $product->id, 'quantity' => 5, 'unit_price' => 50, 'discount' => 0],
        ],
        'payments' => [
            ['payment_method' => 'CASH', 'amount' => 250],
        ],
    ])->assertSessionHasErrors('items.0.quantity');

    expect(Sale::count())->toBe(0);
});

test('store allows pending sale when stock is insufficient', function () {
    $branch = Branch::factory()->create();
    $product = Product::factory()->create(['price' => 50]);
    ProductStock::factory()->create(['product_id' => $product->id, 'branch_id' => $branch->id, 'stock' => 3]);

    $this->post(route('sales.store'), [
        'branch_id' => $branch->id,
        'customer_id' => null,
        'status' => 'PENDING',
        'discount' => 0,
        'tax' => 0,
        'notes' => null,
        'items' => [
            ['product_id' => $product->id, 'quantity' => 5, 'unit_price' => 50, 'discount' => 0],
        ],
    ])->assertRedirect();

    expect(Sale::count())->toBe(1);
});

test('update to completed rejects when stock is insufficient', function () {
    $branch = Branch::factory()->create();
    CashRegister::factory()->create(['branch_id' => $branch->id]);
    $product = Product::factory()->create();
    ProductStock::factory()->create(['product_id' => $product->id, 'branch_id' => $branch->id, 'stock' => 2]);

    $sale = Sale::factory()->pending()->create(['branch_id' => $branch->id]);
    $sale->items()->create([
        'product_id' => $product->id,
        'quantity' => 5,
        'unit_price' => 10,
        'discount' => 0,
        'subtotal' => 50,
    ]);

    $this->put(route('sales.update', $sale), [
        'status' => 'COMPLETED',
        'discount' => 0,
        'tax' => 0,
        'notes' => null,
        'payments' => [
            ['payment_method' => 'CASH', 'amount' => (float) $sale->subtotal],
        ],
    ])->assertSessionHasErrors('status');

    expect($sale->fresh()->status->value)->toBe('PENDING');
    expect(StockMovement::count())->toBe(0);
});

test('process sale stock out throws validation exception and rolls back when stock is insufficient or missing', function () {
    $branch = Branch::factory()->create();
    $product = Product::factory()->create(['price' => 50]);
    ProductStock::factory()->create(['product_id' => $product->id, 'branch_id' => $branch->id, 'stock' => 2]);

    expect(fn () => app(CreateSaleAction::class)->handle([
        'branch_id' => $branch->id,
        'customer_id' => null,
        'status' => 'COMPLETED',
        'items' => [
            ['product_id' => $product->id, 'quantity' => 5, 'unit_price' => 50],
        ],
    ]))->toThrow(ValidationException::class);

    expect(Sale::count())->toBe(0);
    expect(ProductStock::first()->stock)->toBe('2.000');
    expect(StockMovement::count())->toBe(0);

    $otherProduct = Product::factory()->create(['price' => 20]);
    $pendingSale = Sale::factory()->pending()->create(['branch_id' => $branch->id]);
    $pendingSale->items()->create([
        'product_id' => $otherProduct->id,
        'quantity' => 1,
        'unit_price' => 20,
        'discount' => 0,
        'subtotal' => 20,
    ]);

    expect(fn () => app(ProcessSaleStockOutAction::class)->handle($pendingSale))
        ->toThrow(ValidationException::class);
    expect(StockMovement::count())->toBe(0);
});

test('store rejects completed sale when duplicate product lines exceed stock', function () {
    $branch = Branch::factory()->create();
    CashRegister::factory()->create(['branch_id' => $branch->id]);
    $product = Product::factory()->create(['price' => 50]);
    ProductStock::factory()->create(['product_id' => $product->id, 'branch_id' => $branch->id, 'stock' => 5]);

    $this->post(route('sales.store'), [
        'branch_id' => $branch->id,
        'customer_id' => null,
        'status' => 'COMPLETED',
        'discount' => 0,
        'tax' => 0,
        'notes' => null,
        'items' => [
            ['product_id' => $product->id, 'quantity' => 3, 'unit_price' => 50, 'discount' => 0],
            ['product_id' => $product->id, 'quantity' => 3, 'unit_price' => 50, 'discount' => 0],
        ],
        'payments' => [
            ['payment_method' => 'CASH', 'amount' => 300],
        ],
    ])->assertSessionHasErrors('items.1.quantity');

    expect(Sale::count())->toBe(0);
    expect(ProductStock::first()->stock)->toBe('5.000');
});

test('update to completed rejects when duplicate product lines exceed stock', function () {
    $branch = Branch::factory()->create();
    CashRegister::factory()->create(['branch_id' => $branch->id]);
    $product = Product::factory()->create();
    ProductStock::factory()->create(['product_id' => $product->id, 'branch_id' => $branch->id, 'stock' => 5]);

    $sale = Sale::factory()->pending()->create(['branch_id' => $branch->id]);
    $sale->items()->create([
        'product_id' => $product->id,
        'quantity' => 3,
        'unit_price' => 10,
        'discount' => 0,
        'subtotal' => 30,
    ]);
    $sale->items()->create([
        'product_id' => $product->id,
        'quantity' => 3,
        'unit_price' => 10,
        'discount' => 0,
        'subtotal' => 30,
    ]);

    $this->put(route('sales.update', $sale), [
        'status' => 'COMPLETED',
        'discount' => 0,
        'tax' => 0,
        'notes' => null,
        'payments' => [
            ['payment_method' => 'CASH', 'amount' => (float) $sale->subtotal],
        ],
    ])->assertSessionHasErrors('status');

    expect($sale->fresh()->status)->toBe(SaleStatus::Pending);
    expect(StockMovement::count())->toBe(0);
});

test('store completed sale supports mixed payments and exposes change on show', function () {
    $branch = Branch::factory()->create();
    CashRegister::factory()->create(['branch_id' => $branch->id]);
    $product = Product::factory()->create(['price' => 100]);
    ProductStock::factory()->create(['product_id' => $product->id, 'branch_id' => $branch->id, 'stock' => 10]);

    $this->post(route('sales.store'), [
        'branch_id' => $branch->id,
        'customer_id' => null,
        'status' => 'COMPLETED',
        'discount' => 0,
        'tax' => 0,
        'notes' => null,
        'items' => [
            ['product_id' => $product->id, 'quantity' => 2, 'unit_price' => 100, 'discount' => 0],
        ],
        'payments' => [
            ['payment_method' => 'CASH', 'amount' => 120, 'amount_tendered' => 150, 'reference' => null],
            ['payment_method' => 'BANK_TRANSFER', 'amount' => 80, 'amount_tendered' => null, 'reference' => 'TRF-9001'],
        ],
    ])->assertRedirect();

    $sale = Sale::with('payments')->first();
    expect($sale->payments)->toHaveCount(2);

    $this->get(route('sales.show', $sale))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('sales/show')
            ->has('sale.payments', 2)
            ->where('sale.payments.0.payment_method', 'CASH')
            ->where('sale.payments.0.change_amount', '30.00')
            ->where('sale.payments.1.payment_method', 'BANK_TRANSFER')
            ->where('sale.payments.1.reference', 'TRF-9001')
        );
});

test('store rejects completed sale without payments or mismatched payment sum', function () {
    $branch = Branch::factory()->create();
    CashRegister::factory()->create(['branch_id' => $branch->id]);
    $product = Product::factory()->create(['price' => 100]);
    ProductStock::factory()->create(['product_id' => $product->id, 'branch_id' => $branch->id, 'stock' => 10]);

    $this->post(route('sales.store'), [
        'branch_id' => $branch->id,
        'customer_id' => null,
        'status' => 'COMPLETED',
        'discount' => 0,
        'tax' => 0,
        'items' => [
            ['product_id' => $product->id, 'quantity' => 1, 'unit_price' => 100, 'discount' => 0],
        ],
    ])->assertSessionHasErrors('payments');

    $this->post(route('sales.store'), [
        'branch_id' => $branch->id,
        'customer_id' => null,
        'status' => 'COMPLETED',
        'discount' => 0,
        'tax' => 0,
        'items' => [
            ['product_id' => $product->id, 'quantity' => 1, 'unit_price' => 100, 'discount' => 0],
        ],
        'payments' => [
            ['payment_method' => 'CASH', 'amount' => 90],
        ],
    ])->assertSessionHasErrors('payments');

    expect(Sale::count())->toBe(0);
    expect(ProductStock::first()->stock)->toBe('10.000');
});

test('store rejects cash payment when amount tendered is less than amount', function () {
    $branch = Branch::factory()->create();
    CashRegister::factory()->create(['branch_id' => $branch->id]);
    $product = Product::factory()->create(['price' => 100]);
    ProductStock::factory()->create(['product_id' => $product->id, 'branch_id' => $branch->id, 'stock' => 10]);

    $this->post(route('sales.store'), [
        'branch_id' => $branch->id,
        'customer_id' => null,
        'status' => 'COMPLETED',
        'discount' => 0,
        'tax' => 0,
        'items' => [
            ['product_id' => $product->id, 'quantity' => 1, 'unit_price' => 100, 'discount' => 0],
        ],
        'payments' => [
            ['payment_method' => 'CASH', 'amount' => 100, 'amount_tendered' => 80],
        ],
    ])->assertSessionHasErrors('payments.0.amount_tendered');

    expect(Sale::count())->toBe(0);
});

test('update pending to completed requires payments matching total', function () {
    $branch = Branch::factory()->create();
    CashRegister::factory()->create(['branch_id' => $branch->id]);
    $product = Product::factory()->create();
    ProductStock::factory()->create(['product_id' => $product->id, 'branch_id' => $branch->id, 'stock' => 10]);

    $sale = Sale::factory()->pending()->create([
        'branch_id' => $branch->id,
        'subtotal' => 40,
        'discount' => 0,
        'tax' => 0,
        'total' => 40,
    ]);
    $sale->items()->create([
        'product_id' => $product->id,
        'quantity' => 4,
        'unit_price' => 10,
        'discount' => 0,
        'subtotal' => 40,
    ]);

    $this->put(route('sales.update', $sale), [
        'status' => 'COMPLETED',
        'discount' => 0,
        'tax' => 0,
        'notes' => null,
    ])->assertSessionHasErrors('payments');

    expect($sale->fresh()->status)->toBe(SaleStatus::Pending);
    expect(ProductStock::first()->stock)->toBe('10.000');
});

test('update completed sale to cancelled reverses stock and creates stock movement', function () {
    $branch = Branch::factory()->create();
    $product = Product::factory()->create();
    ProductStock::factory()->create(['product_id' => $product->id, 'branch_id' => $branch->id, 'stock' => 5]);

    $sale = Sale::factory()->create(['branch_id' => $branch->id, 'status' => SaleStatus::Completed]);
    $sale->items()->create([
        'product_id' => $product->id,
        'quantity' => 3,
        'unit_price' => 10,
        'discount' => 0,
        'subtotal' => 30,
    ]);

    $this->put(route('sales.update', $sale), [
        'status' => 'CANCELLED',
        'discount' => (float) $sale->discount,
        'tax' => (float) $sale->tax,
        'notes' => 'Error de carga',
    ])->assertRedirect(route('sales.show', $sale));

    expect($sale->fresh()->status)->toBe(SaleStatus::Cancelled);
    expect(ProductStock::first()->stock)->toBe('8.000');
    expect(StockMovement::count())->toBe(1);

    $movement = StockMovement::first();
    expect($movement->type->value)->toBe('IN');
    expect($movement->previous_stock)->toBe('5.000');
    expect($movement->current_stock)->toBe('8.000');
});

test('update rejects invalid sale status transitions', function () {
    $completedSale = Sale::factory()->create(['status' => SaleStatus::Completed]);
    $cancelledSale = Sale::factory()->cancelled()->create();

    $this->put(route('sales.update', $completedSale), [
        'status' => 'PENDING',
        'discount' => (float) $completedSale->discount,
        'tax' => (float) $completedSale->tax,
        'notes' => null,
    ])->assertSessionHasErrors('status');

    $this->put(route('sales.update', $cancelledSale), [
        'status' => 'COMPLETED',
        'discount' => (float) $cancelledSale->discount,
        'tax' => (float) $cancelledSale->tax,
        'notes' => null,
    ])->assertSessionHasErrors('status');
});

test('sale number uses branch prefix and independent sequences without collisions on soft delete', function () {
    $branchOne = Branch::factory()->withSalePrefix('SUC1')->create();
    $branchTwo = Branch::factory()->withSalePrefix('SUC2')->create();
    $defaultBranchA = Branch::factory()->create();
    $defaultBranchB = Branch::factory()->create();
    $product = Product::factory()->create(['price' => 10]);

    $createAction = app(CreateSaleAction::class);

    $saleOne = $createAction->handle([
        'branch_id' => $branchOne->id,
        'customer_id' => null,
        'status' => 'PENDING',
        'items' => [['product_id' => $product->id, 'quantity' => 1, 'unit_price' => 10]],
    ]);
    $saleTwo = $createAction->handle([
        'branch_id' => $branchTwo->id,
        'customer_id' => null,
        'status' => 'PENDING',
        'items' => [['product_id' => $product->id, 'quantity' => 1, 'unit_price' => 10]],
    ]);
    $saleOne->delete();

    $saleOneNext = $createAction->handle([
        'branch_id' => $branchOne->id,
        'customer_id' => null,
        'status' => 'PENDING',
        'items' => [['product_id' => $product->id, 'quantity' => 1, 'unit_price' => 10]],
    ]);
    $defaultSaleA = $createAction->handle([
        'branch_id' => $defaultBranchA->id,
        'customer_id' => null,
        'status' => 'PENDING',
        'items' => [['product_id' => $product->id, 'quantity' => 1, 'unit_price' => 10]],
    ]);
    $defaultSaleB = $createAction->handle([
        'branch_id' => $defaultBranchB->id,
        'customer_id' => null,
        'status' => 'PENDING',
        'items' => [['product_id' => $product->id, 'quantity' => 1, 'unit_price' => 10]],
    ]);

    expect($saleOne->sale_number)->toBe('SUC1-000001')
        ->and($saleTwo->sale_number)->toBe('SUC2-000001')
        ->and($saleOneNext->sale_number)->toBe('SUC1-000002')
        ->and($defaultSaleA->sale_number)->toBe('VTA-000001')
        ->and($defaultSaleB->sale_number)->toBe('VTA-000002');
});

test('create preselects active user default branch and show includes branch details for printing', function () {
    $branch = Branch::factory()->create([
        'is_active' => true,
        'address' => 'Av. Siempre Viva 742',
        'phone' => '555-1234',
    ]);
    $this->user->update(['default_branch_id' => $branch->id]);

    $this->get(route('sales.create'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('sales/create')
            ->where('defaultBranchId', $branch->id)
        );

    $sale = Sale::factory()->create(['branch_id' => $branch->id]);

    $this->get(route('sales.show', $sale))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('sales/show')
            ->where('branch.address', 'Av. Siempre Viva 742')
            ->where('branch.phone', '555-1234')
        );
});

test('show and edit keep showing items of deleted products', function (string $routeName) {
    $product = Product::factory()->create(['name' => 'Leche Entera']);
    $item = SaleItem::factory()->create(['product_id' => $product->id]);
    $product->delete();

    $this->get(route($routeName, $item->sale_id))
        ->assertInertia(fn ($page) => $page->where('sale.items.0.product.name', 'Leche Entera'));
})->with(['sales.show', 'sales.edit']);

test('update rejects modifying discount, tax, or payments on completed and cancelled sales while keeping total intact', function () {
    $completedSale = Sale::factory()->create([
        'status' => SaleStatus::Completed,
        'subtotal' => 200,
        'discount' => 10,
        'tax' => 20,
        'total' => 210,
        'notes' => 'Original',
    ]);
    $completedSale->payments()->create([
        'payment_method' => PaymentMethod::Cash,
        'amount' => 210,
    ]);

    $this->put(route('sales.update', $completedSale), [
        'status' => SaleStatus::Completed->value,
        'discount' => 50,
        'tax' => 35,
        'notes' => 'Intento de cambio',
        'payments' => [
            ['payment_method' => PaymentMethod::DebitCard->value, 'amount' => 185],
        ],
    ])->assertSessionHasErrors(['discount', 'tax', 'payments']);

    $completedSale->refresh();
    expect($completedSale->discount)->toBe('10.00')
        ->and($completedSale->tax)->toBe('20.00')
        ->and($completedSale->total)->toBe('210.00')
        ->and($completedSale->notes)->toBe('Original');

    // Editing only notes on completed sale is allowed
    $this->put(route('sales.update', $completedSale), [
        'status' => SaleStatus::Completed->value,
        'discount' => 10,
        'tax' => 20,
        'notes' => 'Nota actualizada',
    ])->assertRedirect(route('sales.show', $completedSale));

    expect($completedSale->fresh()->notes)->toBe('Nota actualizada')
        ->and($completedSale->fresh()->total)->toBe('210.00');

    // Cancelled sale also rejects financial changes and status changes, but allows notes
    $cancelledSale = Sale::factory()->cancelled()->create([
        'subtotal' => 100,
        'discount' => 5,
        'tax' => 0,
        'total' => 95,
    ]);

    $this->put(route('sales.update', $cancelledSale), [
        'status' => SaleStatus::Cancelled->value,
        'discount' => 15,
        'tax' => 10,
        'notes' => 'Cambio inválido',
    ])->assertSessionHasErrors(['discount', 'tax']);

    expect($cancelledSale->fresh()->total)->toBe('95.00');

    $this->put(route('sales.update', $cancelledSale), [
        'status' => SaleStatus::Cancelled->value,
        'notes' => 'Observación de anulación',
    ])->assertRedirect(route('sales.show', $cancelledSale));

    expect($cancelledSale->fresh()->notes)->toBe('Observación de anulación')
        ->and($cancelledSale->fresh()->total)->toBe('95.00');
});

test('cancelling a completed sale with payments without an open cash register fails and rolls back stock and status', function () {
    $branch = Branch::factory()->create();
    $product = Product::factory()->create(['price' => 50]);
    ProductStock::factory()->create(['product_id' => $product->id, 'branch_id' => $branch->id, 'stock' => 5]);

    $sale = Sale::factory()->create([
        'branch_id' => $branch->id,
        'status' => SaleStatus::Completed,
        'subtotal' => 100,
        'discount' => 0,
        'tax' => 0,
        'total' => 100,
    ]);
    $sale->items()->create([
        'product_id' => $product->id,
        'quantity' => 2,
        'unit_price' => 50,
        'discount' => 0,
        'subtotal' => 100,
    ]);
    $sale->payments()->create([
        'payment_method' => PaymentMethod::Cash,
        'amount' => 100,
    ]);

    // Via HTTP request validation
    $this->put(route('sales.update', $sale), [
        'status' => SaleStatus::Cancelled->value,
        'notes' => 'Sin caja abierta',
    ])->assertSessionHasErrors('status');

    expect($sale->fresh()->status)->toBe(SaleStatus::Completed)
        ->and(ProductStock::first()->stock)->toBe('5.000')
        ->and(StockMovement::count())->toBe(0)
        ->and(CashMovement::count())->toBe(0);

    // Directly via UpdateSaleAction (verifies transaction rollback on ReverseSaleCashMovementsAction failure)
    expect(fn () => app(UpdateSaleAction::class)->handle($sale, [
        'status' => SaleStatus::Cancelled->value,
        'notes' => 'Sin caja abierta',
    ], $this->user->id))->toThrow(
        ValidationException::class,
        'No hay una caja abierta para esta sucursal. Abrí una caja para registrar la devolución de la venta.'
    );

    expect($sale->fresh()->status)->toBe(SaleStatus::Completed)
        ->and(ProductStock::first()->stock)->toBe('5.000')
        ->and(StockMovement::count())->toBe(0)
        ->and(CashMovement::count())->toBe(0);
});

test('cancelling a completed sale with payments and an open cash register reverses stock and records cash refund', function () {
    $branch = Branch::factory()->create();
    $register = CashRegister::factory()->create(['branch_id' => $branch->id]);
    $product = Product::factory()->create(['price' => 50]);
    ProductStock::factory()->create(['product_id' => $product->id, 'branch_id' => $branch->id, 'stock' => 5]);

    $sale = Sale::factory()->create([
        'branch_id' => $branch->id,
        'status' => SaleStatus::Completed,
        'subtotal' => 150,
        'discount' => 0,
        'tax' => 0,
        'total' => 150,
    ]);
    $sale->items()->create([
        'product_id' => $product->id,
        'quantity' => 3,
        'unit_price' => 50,
        'discount' => 0,
        'subtotal' => 150,
    ]);
    $sale->payments()->create([
        'payment_method' => PaymentMethod::Cash,
        'amount' => 150,
    ]);

    $this->put(route('sales.update', $sale), [
        'status' => SaleStatus::Cancelled->value,
        'notes' => 'Devolución aprobada',
    ])->assertRedirect(route('sales.show', $sale));

    expect($sale->fresh()->status)->toBe(SaleStatus::Cancelled)
        ->and(ProductStock::first()->stock)->toBe('8.000');

    $stockMovement = StockMovement::first();
    expect($stockMovement)->not->toBeNull()
        ->and($stockMovement->type)->toBe(StockMovementType::In)
        ->and($stockMovement->reason_code)->toBe(StockMovementReason::SaleReversal)
        ->and($stockMovement->previous_stock)->toBe('5.000')
        ->and($stockMovement->current_stock)->toBe('8.000');

    $cashMovement = CashMovement::where('cash_register_id', $register->id)->first();
    expect($cashMovement)->not->toBeNull()
        ->and($cashMovement->type)->toBe(CashMovementType::SaleRefund)
        ->and($cashMovement->amount)->toBe('150.00')
        ->and($cashMovement->sale_id)->toBe($sale->id);
});
