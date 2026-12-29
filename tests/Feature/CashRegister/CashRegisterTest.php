<?php

use App\Enums\CashMovementType;
use App\Enums\CashRegisterStatus;
use App\Enums\PaymentMethod;
use App\Enums\SaleStatus;
use App\Models\Branches\Branch;
use App\Models\CashRegister\CashMovement;
use App\Models\CashRegister\CashRegister;
use App\Models\Catalog\Product;
use App\Models\Inventory\ProductStock;
use App\Models\Sales\Sale;
use App\Models\Users\User;
use Illuminate\Support\Facades\Auth;

beforeEach(function () {
    $this->user = User::factory()->admin()->create();
    $this->actingAs($this->user);
});

test('guests cannot access cash registers', function () {
    Auth::logout();

    $this->get(route('cash-registers.index'))->assertRedirect(route('login'));
});

test('index renders cash register page with active register and closed history', function () {
    $branch = Branch::factory()->create();
    CashRegister::factory()->closed(1500, 1500)->create(['branch_id' => $branch->id]);
    CashRegister::factory()->create(['branch_id' => $branch->id, 'opening_amount' => 500]);

    $this->get(route('cash-registers.index', ['branch_id' => $branch->id]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('cash-registers/index')
            ->where('selectedBranchId', $branch->id)
            ->where('activeRegister.status', 'OPEN')
            ->where('activeRegister.summary.opening_amount', '500.00')
            ->has('closedRegisters.data', 1)
            ->has('manualMovementTypes', count(CashMovementType::manualCases()))
            ->has('paymentMethods', count(PaymentMethod::cases()))
        );
});

test('store opens a cash register for a branch and blocks duplicate open register', function () {
    $branch = Branch::factory()->create();

    $this->post(route('cash-registers.store'), [
        'branch_id' => $branch->id,
        'opening_amount' => 1250.50,
        'notes' => 'Turno mañana',
    ])->assertRedirect(route('cash-registers.index', ['branch_id' => $branch->id]));

    $register = CashRegister::first();
    expect($register->status)->toBe(CashRegisterStatus::Open)
        ->and($register->opening_amount)->toBe('1250.50')
        ->and($register->opened_by_user_id)->toBe($this->user->id)
        ->and($register->notes)->toBe('Turno mañana');

    $this->post(route('cash-registers.store'), [
        'branch_id' => $branch->id,
        'opening_amount' => 500,
    ])->assertSessionHasErrors('branch_id');

    expect(CashRegister::count())->toBe(1);
});

test('different branches can each have an open cash register simultaneously', function () {
    $branchA = Branch::factory()->create();
    $branchB = Branch::factory()->create();

    $this->post(route('cash-registers.store'), [
        'branch_id' => $branchA->id,
        'opening_amount' => 500,
    ])->assertRedirect();

    $this->post(route('cash-registers.store'), [
        'branch_id' => $branchB->id,
        'opening_amount' => 800,
    ])->assertRedirect();

    expect(CashRegister::open()->count())->toBe(2);
});

test('storeMovement records manual movements and rejects closed registers', function () {
    $openRegister = CashRegister::factory()->create(['opening_amount' => 1000]);

    $this->post(route('cash-registers.movements.store', $openRegister), [
        'type' => 'EXPENSE',
        'payment_method' => 'CASH',
        'amount' => 150,
        'description' => 'Pago de flete',
    ])->assertRedirect(route('cash-registers.index', ['branch_id' => $openRegister->branch_id]));

    $movement = CashMovement::first();
    expect($movement->type)->toBe(CashMovementType::Expense)
        ->and($movement->payment_method)->toBe(PaymentMethod::Cash)
        ->and($movement->amount)->toBe('150.00')
        ->and($movement->description)->toBe('Pago de flete');

    $closedRegister = CashRegister::factory()->closed()->create();

    $this->post(route('cash-registers.movements.store', $closedRegister), [
        'type' => 'INCOME',
        'payment_method' => 'CASH',
        'amount' => 100,
        'description' => 'Ingreso tardío',
    ])->assertSessionHasErrors('amount');
});

test('completed sale requires an open cash register for the branch', function () {
    $branch = Branch::factory()->create();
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
            ['payment_method' => 'CASH', 'amount' => 100],
        ],
    ])->assertSessionHasErrors('branch_id');

    expect(Sale::count())->toBe(0);
    expect(ProductStock::first()->stock)->toBe('10.000');
});

test('multiple employees selling in the same branch record movements in the shared open register and close calculates exact arqueo', function () {
    $branch = Branch::factory()->create();
    $product = Product::factory()->create(['price' => 100]);
    ProductStock::factory()->create(['product_id' => $product->id, 'branch_id' => $branch->id, 'stock' => 20]);

    $register = CashRegister::factory()->create([
        'branch_id' => $branch->id,
        'opened_by_user_id' => $this->user->id,
        'opening_amount' => 1000,
    ]);

    // Employee 1 makes a mixed payment sale: $120 cash + $80 transfer
    $this->post(route('sales.store'), [
        'branch_id' => $branch->id,
        'customer_id' => null,
        'status' => 'COMPLETED',
        'discount' => 0,
        'tax' => 0,
        'items' => [
            ['product_id' => $product->id, 'quantity' => 2, 'unit_price' => 100, 'discount' => 0],
        ],
        'payments' => [
            ['payment_method' => 'CASH', 'amount' => 120, 'amount_tendered' => 150],
            ['payment_method' => 'BANK_TRANSFER', 'amount' => 80, 'reference' => 'TRF-1'],
        ],
    ])->assertRedirect();

    // Employee 2 sells $100 in cash into the SAME branch register
    $secondEmployee = User::factory()->admin()->create();
    $this->actingAs($secondEmployee);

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
            ['payment_method' => 'CASH', 'amount' => 100],
        ],
    ])->assertRedirect();

    // Manual movements: +$50 income (cash), -$70 expense (cash), -$200 withdrawal (cash)
    $this->post(route('cash-registers.movements.store', $register), [
        'type' => 'INCOME',
        'payment_method' => 'CASH',
        'amount' => 50,
        'description' => 'Cambio ingresado',
    ])->assertRedirect();

    $this->post(route('cash-registers.movements.store', $register), [
        'type' => 'EXPENSE',
        'payment_method' => 'CASH',
        'amount' => 70,
        'description' => 'Bolsas y cinta',
    ])->assertRedirect();

    $this->post(route('cash-registers.movements.store', $register), [
        'type' => 'WITHDRAWAL',
        'payment_method' => 'CASH',
        'amount' => 200,
        'description' => 'Retiro a caja fuerte',
    ])->assertRedirect();

    // Expected cash = 1000 + 120 + 100 + 50 - 70 - 200 = 1000.00
    // Actual counted = 985.00 => difference = -15.00
    $this->post(route('cash-registers.close', $register), [
        'actual_closing_amount' => 985,
        'notes' => 'Faltan $15 de cambio',
    ])->assertRedirect(route('cash-registers.show', $register));

    $closed = $register->fresh();
    expect($closed->status)->toBe(CashRegisterStatus::Closed)
        ->and($closed->closed_by_user_id)->toBe($secondEmployee->id)
        ->and($closed->expected_closing_amount)->toBe('1000.00')
        ->and($closed->actual_closing_amount)->toBe('985.00')
        ->and($closed->difference)->toBe('-15.00');

    // Cannot close an already closed register
    $this->post(route('cash-registers.close', $closed), [
        'actual_closing_amount' => 985,
    ])->assertSessionHasErrors('actual_closing_amount');
});

test('cancelling or deleting a completed sale records sale refund movements in the open cash register', function () {
    $branch = Branch::factory()->create();
    $product = Product::factory()->create(['price' => 100]);
    ProductStock::factory()->create(['product_id' => $product->id, 'branch_id' => $branch->id, 'stock' => 10]);

    $register = CashRegister::factory()->create([
        'branch_id' => $branch->id,
        'opening_amount' => 500,
    ]);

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
            ['payment_method' => 'CASH', 'amount' => 100],
        ],
    ])->assertRedirect();

    $sale = Sale::first();

    $this->put(route('sales.update', $sale), [
        'status' => SaleStatus::Cancelled->value,
        'discount' => 0,
        'tax' => 0,
        'notes' => 'Anulada',
    ])->assertRedirect(route('sales.show', $sale));

    $refunds = CashMovement::where('cash_register_id', $register->id)
        ->where('type', CashMovementType::SaleRefund)
        ->get();

    expect($refunds)->toHaveCount(1)
        ->and($refunds->first()->amount)->toBe('100.00')
        ->and($refunds->first()->sale_id)->toBe($sale->id);

    $this->get(route('cash-registers.show', $register))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('cash-registers/show')
            ->where('cashRegister.summary.expected_cash', '500.00')
            ->where('cashRegister.summary.total_sales', '100.00')
            ->where('cashRegister.summary.total_refunds', '100.00')
        );
});

test('cash registers index defaults to authenticated user default branch', function () {
    Branch::factory()->create(['name' => 'A Casa Central', 'is_active' => true]);
    $userBranch = Branch::factory()->create(['name' => 'Z Sucursal Sur', 'is_active' => true]);
    $this->user->update(['default_branch_id' => $userBranch->id]);

    $this->get(route('cash-registers.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('cash-registers/index')
            ->where('selectedBranchId', $userBranch->id)
        );
});
