<?php

use App\Enums\StockMovementReason;
use App\Enums\StockMovementType;
use App\Models\Branches\Branch;
use App\Models\Catalog\Product;
use App\Models\Inventory\ProductStock;
use App\Models\Inventory\StockMovement;
use App\Models\Inventory\StockTransfer;
use App\Models\Users\User;

beforeEach(function () {
    $this->user = User::factory()->create();
    $this->actingAs($this->user);
});

test('index and create pages render for employees and admins', function () {
    StockTransfer::factory()->count(2)->create();

    $this->get(route('stock-transfers.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('stock-transfers/index')
            ->has('transfers.data', 2)
            ->has('branches')
        );

    $this->get(route('stock-transfers.create'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('stock-transfers/create')
            ->has('branches')
            ->has('products')
        );
});

test('store transfers stock atomically between branches and links both movements', function () {
    $branchA = Branch::factory()->create(['name' => 'Casa Central']);
    $branchB = Branch::factory()->create(['name' => 'Sucursal Norte']);
    $product = Product::factory()->create();

    ProductStock::factory()->create([
        'product_id' => $product->id,
        'branch_id' => $branchA->id,
        'stock' => 20,
    ]);

    $response = $this->post(route('stock-transfers.store'), [
        'from_branch_id' => $branchA->id,
        'to_branch_id' => $branchB->id,
        'notes' => 'Reposición semanal',
        'items' => [
            ['product_id' => $product->id, 'quantity' => 7],
        ],
    ]);

    $transfer = StockTransfer::query()->firstOrFail();

    $response->assertRedirect(route('stock-transfers.show', $transfer));

    expect($transfer->transfer_number)->toStartWith('TRF-')
        ->and($transfer->user_id)->toBe($this->user->id)
        ->and($transfer->notes)->toBe('Reposición semanal')
        ->and($transfer->items)->toHaveCount(1);

    expect((float) ProductStock::where('product_id', $product->id)->where('branch_id', $branchA->id)->value('stock'))->toBe(13.0)
        ->and((float) ProductStock::where('product_id', $product->id)->where('branch_id', $branchB->id)->value('stock'))->toBe(7.0);

    $outMovement = StockMovement::where('type', StockMovementType::TransferOut)->firstOrFail();
    $inMovement = StockMovement::where('type', StockMovementType::TransferIn)->firstOrFail();

    expect($outMovement->branch_id)->toBe($branchA->id)
        ->and((float) $outMovement->delta)->toBe(-7.0)
        ->and((float) $outMovement->previous_stock)->toBe(20.0)
        ->and((float) $outMovement->current_stock)->toBe(13.0)
        ->and($outMovement->reason_code)->toBe(StockMovementReason::Transfer)
        ->and($outMovement->reference_type)->toBe(StockTransfer::class)
        ->and($outMovement->reference_id)->toBe($transfer->id);

    expect($inMovement->branch_id)->toBe($branchB->id)
        ->and((float) $inMovement->delta)->toBe(7.0)
        ->and((float) $inMovement->previous_stock)->toBe(0.0)
        ->and((float) $inMovement->current_stock)->toBe(7.0)
        ->and($inMovement->reason_code)->toBe(StockMovementReason::Transfer)
        ->and($inMovement->reference_type)->toBe(StockTransfer::class)
        ->and($inMovement->reference_id)->toBe($transfer->id);

    $this->get(route('stock-transfers.show', $transfer))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('stock-transfers/show')
            ->where('transfer.transfer_number', $transfer->transfer_number)
            ->has('transfer.items', 1)
        );
});

test('store rolls back completely when any item has insufficient stock', function () {
    $branchA = Branch::factory()->create();
    $branchB = Branch::factory()->create();
    $productOk = Product::factory()->create();
    $productShort = Product::factory()->create();

    ProductStock::factory()->create(['product_id' => $productOk->id, 'branch_id' => $branchA->id, 'stock' => 20]);
    ProductStock::factory()->create(['product_id' => $productShort->id, 'branch_id' => $branchA->id, 'stock' => 3]);

    $this->post(route('stock-transfers.store'), [
        'from_branch_id' => $branchA->id,
        'to_branch_id' => $branchB->id,
        'items' => [
            ['product_id' => $productOk->id, 'quantity' => 5],
            ['product_id' => $productShort->id, 'quantity' => 10],
        ],
    ])->assertSessionHasErrors('items.1.quantity');

    expect(StockTransfer::count())->toBe(0)
        ->and(StockMovement::count())->toBe(0)
        ->and((float) ProductStock::where('product_id', $productOk->id)->where('branch_id', $branchA->id)->value('stock'))->toBe(20.0)
        ->and((float) ProductStock::where('product_id', $productShort->id)->where('branch_id', $branchA->id)->value('stock'))->toBe(3.0)
        ->and(ProductStock::where('branch_id', $branchB->id)->count())->toBe(0);
});

test('store rejects transferring to the same branch', function () {
    $branch = Branch::factory()->create();
    $product = Product::factory()->create();
    ProductStock::factory()->create(['product_id' => $product->id, 'branch_id' => $branch->id, 'stock' => 10]);

    $this->post(route('stock-transfers.store'), [
        'from_branch_id' => $branch->id,
        'to_branch_id' => $branch->id,
        'items' => [
            ['product_id' => $product->id, 'quantity' => 2],
        ],
    ])->assertSessionHasErrors('to_branch_id');

    expect(StockTransfer::count())->toBe(0);
});
