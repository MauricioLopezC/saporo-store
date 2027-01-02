<?php

use App\Enums\StockMovementReason;
use App\Enums\StockMovementType;
use App\Models\Branches\Branch;
use App\Models\Catalog\Product;
use App\Models\Inventory\ProductStock;
use App\Models\Inventory\StockMovement;
use App\Models\Inventory\StockTransfer;
use App\Models\Purchases\Purchase;
use App\Models\Sales\Sale;
use App\Models\Users\User;

beforeEach(function () {
    $this->user = User::factory()->admin()->create();
    $this->actingAs($this->user);
});

test('product show returns branch stocks, paginated kardex, filters, and accurate period summary', function () {
    $branchA = Branch::factory()->create(['name' => 'Central']);
    $branchB = Branch::factory()->create(['name' => 'Norte']);
    $product = Product::factory()->create(['name' => 'Tornillo 10mm', 'sku' => 'TOR-010']);

    ProductStock::factory()->create([
        'product_id' => $product->id,
        'branch_id' => $branchA->id,
        'stock' => 15,
        'min_stock' => 20,
        'location' => 'Estante A1',
    ]);
    ProductStock::factory()->create([
        'product_id' => $product->id,
        'branch_id' => $branchB->id,
        'stock' => 40,
        'min_stock' => 5,
        'location' => 'Depósito B2',
    ]);

    $m1 = StockMovement::create([
        'product_id' => $product->id,
        'branch_id' => $branchA->id,
        'user_id' => $this->user->id,
        'type' => StockMovementType::In,
        'quantity' => 20,
        'delta' => 20,
        'previous_stock' => 0,
        'current_stock' => 20,
        'reason' => 'Stock inicial',
        'reason_code' => StockMovementReason::InitialStock,
    ]);
    $m1->forceFill(['created_at' => '2026-05-01 10:00:00'])->save();

    $m2 = StockMovement::create([
        'product_id' => $product->id,
        'branch_id' => $branchA->id,
        'user_id' => $this->user->id,
        'type' => StockMovementType::Out,
        'quantity' => 5,
        'delta' => -5,
        'previous_stock' => 20,
        'current_stock' => 15,
        'reason' => 'Rotura',
        'reason_code' => StockMovementReason::DamageLoss,
    ]);
    $m2->forceFill(['created_at' => '2026-05-10 15:00:00'])->save();

    $m3 = StockMovement::create([
        'product_id' => $product->id,
        'branch_id' => $branchB->id,
        'user_id' => $this->user->id,
        'type' => StockMovementType::In,
        'quantity' => 40,
        'delta' => 40,
        'previous_stock' => 0,
        'current_stock' => 40,
        'reason' => 'Ingreso Norte',
        'reason_code' => StockMovementReason::InitialStock,
    ]);
    $m3->forceFill(['created_at' => '2026-05-15 12:00:00'])->save();

    $this->get(route('products.show', $product))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('products/show')
            ->has('stocks', 2)
            ->where('stocks.0.is_low_stock', true)
            ->where('stocks.1.is_low_stock', false)
            ->has('kardex.data', 3)
            ->where('kardexSummary.total_in', 60)
            ->where('kardexSummary.total_out', 5)
            ->where('kardexSummary.net_change', 55)
        );

    $this->get(route('products.show', [
        'product' => $product->id,
        'branch_id' => $branchA->id,
        'date_from' => '2026-05-05',
        'date_to' => '2026-05-12',
    ]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('kardex.data', 1)
            ->where('kardexSummary.total_in', 0)
            ->where('kardexSummary.total_out', 5)
            ->where('kardexSummary.net_change', -5)
        );
});

test('stock movements index filters by product search, product_id, user_id, and resolves origin document links', function () {
    $otherUser = User::factory()->create();
    $branch = Branch::factory()->create();
    $productA = Product::factory()->create(['name' => 'Pintura Blanca', 'sku' => 'PIN-001']);
    $productB = Product::factory()->create(['name' => 'Brocha 2 Pulgadas', 'sku' => 'BRO-002']);

    $sale = Sale::factory()->create(['branch_id' => $branch->id]);
    $purchase = Purchase::factory()->create(['branch_id' => $branch->id]);
    $transfer = StockTransfer::factory()->create(['from_branch_id' => $branch->id]);

    StockMovement::create([
        'product_id' => $productA->id,
        'branch_id' => $branch->id,
        'user_id' => $this->user->id,
        'type' => StockMovementType::Out,
        'quantity' => 2,
        'delta' => -2,
        'previous_stock' => 10,
        'current_stock' => 8,
        'reason' => "Venta {$sale->sale_number}",
        'reason_code' => StockMovementReason::Sale,
        'reference_type' => Sale::class,
        'reference_id' => $sale->id,
    ]);

    StockMovement::create([
        'product_id' => $productB->id,
        'branch_id' => $branch->id,
        'user_id' => $otherUser->id,
        'type' => StockMovementType::In,
        'quantity' => 12,
        'delta' => 12,
        'previous_stock' => 0,
        'current_stock' => 12,
        'reason' => "Compra {$purchase->purchase_number}",
        'reason_code' => StockMovementReason::Purchase,
        'reference_type' => Purchase::class,
        'reference_id' => $purchase->id,
    ]);

    StockMovement::create([
        'product_id' => $productA->id,
        'branch_id' => $branch->id,
        'user_id' => $otherUser->id,
        'type' => StockMovementType::TransferOut,
        'quantity' => 3,
        'delta' => -3,
        'previous_stock' => 8,
        'current_stock' => 5,
        'reason' => "Transferencia {$transfer->transfer_number}",
        'reason_code' => StockMovementReason::Transfer,
        'reference_type' => StockTransfer::class,
        'reference_id' => $transfer->id,
    ]);

    $this->get(route('stock-movements.index', ['search' => 'PIN-001']))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('movements.data', 2)
            ->where('movements.data.0.reference_label', $transfer->transfer_number)
            ->where('movements.data.0.reference_url', route('stock-transfers.show', $transfer->id))
            ->where('movements.data.1.reference_label', $sale->sale_number)
            ->where('movements.data.1.reference_url', route('sales.show', $sale->id))
        );

    $this->get(route('stock-movements.index', ['product_id' => $productB->id, 'user_id' => $otherUser->id]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('movements.data', 1)
            ->where('movements.data.0.reference_label', $purchase->purchase_number)
            ->where('movements.data.0.reference_url', route('purchases.show', $purchase->id))
        );
});
