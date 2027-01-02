<?php

use App\Enums\ProductUnit;
use App\Enums\PurchaseStatus;
use App\Enums\StockMovementType;
use App\Models\Branches\Branch;
use App\Models\Catalog\PriceChange;
use App\Models\Catalog\Product;
use App\Models\Inventory\ProductStock;
use App\Models\Inventory\StockMovement;
use App\Models\Purchases\Purchase;
use App\Models\Purchases\PurchaseItem;
use App\Models\Suppliers\Supplier;
use App\Models\Users\User;
use Illuminate\Support\Facades\Auth;

beforeEach(function () {
    $this->user = User::factory()->admin()->create();
    $this->actingAs($this->user);
});

test('guests cannot access purchases', function () {
    Auth::logout();

    $this->get(route('purchases.index'))->assertRedirect(route('login'));
});

test('index lists purchases and filters by status, branch, supplier, and search', function () {
    $branchA = Branch::factory()->create();
    $branchB = Branch::factory()->create();
    $supplierA = Supplier::factory()->create();
    $supplierB = Supplier::factory()->create();

    $target = Purchase::factory()->ordered()->create([
        'purchase_number' => 'CMP-000101',
        'invoice_number' => 'FC-A-0001-00009999',
        'branch_id' => $branchA->id,
        'supplier_id' => $supplierA->id,
        'user_id' => $this->user->id,
    ]);

    Purchase::factory()->draft()->create([
        'purchase_number' => 'CMP-000102',
        'invoice_number' => 'FC-B-0002-00001111',
        'branch_id' => $branchB->id,
        'supplier_id' => $supplierB->id,
        'user_id' => $this->user->id,
    ]);

    $this->get(route('purchases.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('purchases/index')
            ->has('purchases.data', 2)
        );

    $this->get(route('purchases.index', [
        'status' => PurchaseStatus::Ordered->value,
        'branch_id' => $branchA->id,
        'supplier_id' => $supplierA->id,
        'search' => 'fc-a-0001-00009999',
    ]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('purchases.data', 1)
            ->where('purchases.data.0.id', $target->id)
        );
});

test('creates a draft purchase with sequential number and items without modifying stock', function () {
    $branch = Branch::factory()->create();
    $supplier = Supplier::factory()->create();
    $productA = Product::factory()->create(['supplier_id' => $supplier->id, 'cost' => 150]);
    $productB = Product::factory()->create(['supplier_id' => $supplier->id, 'cost' => 300, 'unit' => ProductUnit::Kilogramo]);

    ProductStock::factory()->create([
        'product_id' => $productA->id,
        'branch_id' => $branch->id,
        'stock' => 5,
    ]);

    $response = $this->post(route('purchases.store'), [
        'branch_id' => $branch->id,
        'supplier_id' => $supplier->id,
        'invoice_number' => 'FC-A-0001-00000042',
        'notes' => 'Reposición semanal',
        'items' => [
            ['product_id' => $productA->id, 'quantity' => 10, 'unit_cost' => 160],
            ['product_id' => $productB->id, 'quantity' => 2.5, 'unit_cost' => 320],
        ],
    ]);

    $purchase = Purchase::query()->firstOrFail();

    $response->assertRedirect(route('purchases.show', $purchase));

    expect($purchase->purchase_number)->toBe('CMP-000001')
        ->and($purchase->status)->toBe(PurchaseStatus::Draft)
        ->and((float) $purchase->total)->toBe(2400.0)
        ->and($purchase->items)->toHaveCount(2);

    expect((float) ProductStock::where('product_id', $productA->id)->where('branch_id', $branch->id)->value('stock'))->toBe(5.0)
        ->and(StockMovement::count())->toBe(0);
});

test('marks a draft purchase as ordered and rejects non-draft purchases', function () {
    $branch = Branch::factory()->create();
    $supplier = Supplier::factory()->create();

    $purchase = Purchase::factory()->draft()->create([
        'branch_id' => $branch->id,
        'supplier_id' => $supplier->id,
        'user_id' => $this->user->id,
    ]);

    $this->post(route('purchases.order', $purchase))
        ->assertRedirect(route('purchases.show', $purchase));

    expect($purchase->fresh()->status)->toBe(PurchaseStatus::Ordered);

    $this->post(route('purchases.order', $purchase))
        ->assertSessionHasErrors('status');
});

test('updates a draft or ordered purchase and blocks direct transition to received', function () {
    $branch = Branch::factory()->create();
    $supplier = Supplier::factory()->create();
    $product = Product::factory()->create(['supplier_id' => $supplier->id]);

    $purchase = Purchase::factory()->draft()->create([
        'branch_id' => $branch->id,
        'supplier_id' => $supplier->id,
        'user_id' => $this->user->id,
        'total' => 500,
    ]);
    PurchaseItem::factory()->create([
        'purchase_id' => $purchase->id,
        'product_id' => $product->id,
        'quantity' => 5,
        'unit_cost' => 100,
        'subtotal' => 500,
    ]);

    $this->put(route('purchases.update', $purchase), [
        'branch_id' => $branch->id,
        'supplier_id' => $supplier->id,
        'status' => PurchaseStatus::Ordered->value,
        'invoice_number' => 'REM-123',
        'notes' => 'Confirmado con proveedor',
        'items' => [
            ['product_id' => $product->id, 'quantity' => 8, 'unit_cost' => 125],
        ],
    ])->assertRedirect(route('purchases.show', $purchase));

    $purchase->refresh();
    expect($purchase->status)->toBe(PurchaseStatus::Ordered)
        ->and((float) $purchase->total)->toBe(1000.0)
        ->and($purchase->invoice_number)->toBe('REM-123');

    $this->put(route('purchases.update', $purchase), [
        'branch_id' => $branch->id,
        'supplier_id' => $supplier->id,
        'status' => PurchaseStatus::Received->value,
        'items' => [
            ['product_id' => $product->id, 'quantity' => 8, 'unit_cost' => 125],
        ],
    ])->assertSessionHasErrors('status');
});

test('receiving a purchase adds stock, creates IN movements, and optionally updates product cost', function () {
    $branch = Branch::factory()->create();
    $supplier = Supplier::factory()->create();
    $existingStockProduct = Product::factory()->create(['supplier_id' => $supplier->id, 'cost' => 100]);
    $newStockProduct = Product::factory()->create(['supplier_id' => $supplier->id, 'cost' => 200]);

    ProductStock::factory()->create([
        'product_id' => $existingStockProduct->id,
        'branch_id' => $branch->id,
        'stock' => 4,
        'min_stock' => 10,
    ]);

    $purchase = Purchase::factory()->ordered()->create([
        'purchase_number' => 'CMP-000500',
        'branch_id' => $branch->id,
        'supplier_id' => $supplier->id,
        'user_id' => $this->user->id,
        'total' => 2500,
    ]);
    PurchaseItem::factory()->create([
        'purchase_id' => $purchase->id,
        'product_id' => $existingStockProduct->id,
        'quantity' => 10,
        'unit_cost' => 120,
        'subtotal' => 1200,
    ]);
    PurchaseItem::factory()->create([
        'purchase_id' => $purchase->id,
        'product_id' => $newStockProduct->id,
        'quantity' => 5,
        'unit_cost' => 260,
        'subtotal' => 1300,
    ]);

    $this->post(route('purchases.receive', $purchase), [
        'invoice_number' => 'FC-A-0001-00005555',
        'update_product_cost' => true,
    ])->assertRedirect(route('purchases.show', $purchase));

    $purchase->refresh();
    expect($purchase->status)->toBe(PurchaseStatus::Received)
        ->and($purchase->received_at)->not->toBeNull()
        ->and($purchase->invoice_number)->toBe('FC-A-0001-00005555');

    $stock1 = ProductStock::where('product_id', $existingStockProduct->id)->where('branch_id', $branch->id)->firstOrFail();
    $stock2 = ProductStock::where('product_id', $newStockProduct->id)->where('branch_id', $branch->id)->firstOrFail();

    expect((float) $stock1->stock)->toBe(14.0)
        ->and((float) $stock2->stock)->toBe(5.0);

    $movement1 = StockMovement::where('product_id', $existingStockProduct->id)->where('reference_id', $purchase->id)->firstOrFail();
    $movement2 = StockMovement::where('product_id', $newStockProduct->id)->where('reference_id', $purchase->id)->firstOrFail();

    expect($movement1->type)->toBe(StockMovementType::In)
        ->and((float) $movement1->previous_stock)->toBe(4.0)
        ->and((float) $movement1->current_stock)->toBe(14.0)
        ->and($movement1->reason)->toBe('Compra CMP-000500');

    expect($movement2->type)->toBe(StockMovementType::In)
        ->and((float) $movement2->previous_stock)->toBe(0.0)
        ->and((float) $movement2->current_stock)->toBe(5.0);

    expect((float) $existingStockProduct->fresh()->cost)->toBe(120.0)
        ->and((float) $newStockProduct->fresh()->cost)->toBe(260.0);

    // Receiving a second time is rejected and does not double-increment stock
    $this->post(route('purchases.receive', $purchase), [
        'update_product_cost' => true,
    ])->assertSessionHasErrors('status');

    expect((float) $stock1->fresh()->stock)->toBe(14.0)
        ->and(StockMovement::where('reference_id', $purchase->id)->count())->toBe(2);
});

test('receiving a purchase preserves product cost when update_product_cost is false', function () {
    $branch = Branch::factory()->create();
    $supplier = Supplier::factory()->create();
    $product = Product::factory()->create(['supplier_id' => $supplier->id, 'cost' => 100]);

    $purchase = Purchase::factory()->draft()->create([
        'branch_id' => $branch->id,
        'supplier_id' => $supplier->id,
        'user_id' => $this->user->id,
    ]);
    PurchaseItem::factory()->create([
        'purchase_id' => $purchase->id,
        'product_id' => $product->id,
        'quantity' => 3,
        'unit_cost' => 185,
        'subtotal' => 555,
    ]);

    $this->post(route('purchases.receive', $purchase), [
        'update_product_cost' => false,
    ])->assertRedirect(route('purchases.show', $purchase));

    expect((float) $product->fresh()->cost)->toBe(100.0)
        ->and(PriceChange::count())->toBe(0);
});

test('receiving a purchase with update_product_cost records price change audit when cost changes', function () {
    $branch = Branch::factory()->create();
    $supplier = Supplier::factory()->create();
    $product = Product::factory()->create([
        'supplier_id' => $supplier->id,
        'price' => 350.50,
        'cost' => 100.00,
    ]);

    $purchase = Purchase::factory()->ordered()->create([
        'purchase_number' => 'CMP-000601',
        'branch_id' => $branch->id,
        'supplier_id' => $supplier->id,
        'user_id' => $this->user->id,
    ]);
    PurchaseItem::factory()->create([
        'purchase_id' => $purchase->id,
        'product_id' => $product->id,
        'quantity' => 5,
        'unit_cost' => 145.75,
        'subtotal' => 728.75,
    ]);

    $this->post(route('purchases.receive', $purchase), [
        'update_product_cost' => true,
    ])->assertRedirect(route('purchases.show', $purchase));

    expect((float) $product->fresh()->cost)->toBe(145.75)
        ->and(PriceChange::count())->toBe(1);

    $priceChange = PriceChange::query()->firstOrFail();

    expect($priceChange->product_id)->toBe($product->id)
        ->and($priceChange->user_id)->toBe($this->user->id)
        ->and($priceChange->previous_price)->toBe('350.50')
        ->and($priceChange->new_price)->toBe('350.50')
        ->and($priceChange->previous_cost)->toBe('100.00')
        ->and($priceChange->new_cost)->toBe('145.75')
        ->and($priceChange->percentage)->toBeNull()
        ->and($priceChange->batch_id)->toBeNull()
        ->and($priceChange->reason)->toBe('Recepción compra CMP-000601');
});

test('receiving a purchase with update_product_cost skips price change audit when cost is unchanged', function () {
    $branch = Branch::factory()->create();
    $supplier = Supplier::factory()->create();
    $product = Product::factory()->create([
        'supplier_id' => $supplier->id,
        'price' => 350.00,
        'cost' => 120.50,
    ]);

    $purchase = Purchase::factory()->ordered()->create([
        'purchase_number' => 'CMP-000602',
        'branch_id' => $branch->id,
        'supplier_id' => $supplier->id,
        'user_id' => $this->user->id,
    ]);
    PurchaseItem::factory()->create([
        'purchase_id' => $purchase->id,
        'product_id' => $product->id,
        'quantity' => 4,
        'unit_cost' => 120.50,
        'subtotal' => 482.00,
    ]);

    $this->post(route('purchases.receive', $purchase), [
        'update_product_cost' => true,
    ])->assertRedirect(route('purchases.show', $purchase));

    expect((float) $product->fresh()->cost)->toBe(120.50)
        ->and(PriceChange::count())->toBe(0);
});

test('received purchases cannot be edited or deleted, while draft purchases can be deleted', function () {
    $branch = Branch::factory()->create();
    $supplier = Supplier::factory()->create();
    $product = Product::factory()->create(['supplier_id' => $supplier->id]);

    $received = Purchase::factory()->received()->create([
        'branch_id' => $branch->id,
        'supplier_id' => $supplier->id,
        'user_id' => $this->user->id,
    ]);

    $this->get(route('purchases.edit', $received))
        ->assertRedirect(route('purchases.show', $received));

    $this->put(route('purchases.update', $received), [
        'branch_id' => $branch->id,
        'supplier_id' => $supplier->id,
        'status' => PurchaseStatus::Cancelled->value,
        'items' => [
            ['product_id' => $product->id, 'quantity' => 1, 'unit_cost' => 100],
        ],
    ])->assertSessionHasErrors('status');

    $this->delete(route('purchases.destroy', $received))
        ->assertSessionHasErrors('status');

    expect($received->fresh()->trashed())->toBeFalse();

    $draft = Purchase::factory()->draft()->create([
        'branch_id' => $branch->id,
        'supplier_id' => $supplier->id,
        'user_id' => $this->user->id,
    ]);

    $this->delete(route('purchases.destroy', $draft))
        ->assertRedirect(route('purchases.index'));

    expect($draft->fresh()->trashed())->toBeTrue();
});

test('create prefills draft items from low stock alerts grouped by branch and supplier', function () {
    $branch = Branch::factory()->create(['is_active' => true]);
    $supplierA = Supplier::factory()->create(['is_active' => true]);
    $supplierB = Supplier::factory()->create(['is_active' => true]);

    $lowProduct = Product::factory()->create([
        'supplier_id' => $supplierA->id,
        'cost' => 450,
        'is_active' => true,
    ]);
    $otherSupplierLowProduct = Product::factory()->create([
        'supplier_id' => $supplierB->id,
        'cost' => 200,
        'is_active' => true,
    ]);
    $healthyProduct = Product::factory()->create([
        'supplier_id' => $supplierA->id,
        'cost' => 100,
        'is_active' => true,
    ]);

    ProductStock::factory()->create([
        'product_id' => $lowProduct->id,
        'branch_id' => $branch->id,
        'stock' => 2,
        'min_stock' => 10,
    ]);
    ProductStock::factory()->create([
        'product_id' => $otherSupplierLowProduct->id,
        'branch_id' => $branch->id,
        'stock' => 0,
        'min_stock' => 5,
    ]);
    ProductStock::factory()->create([
        'product_id' => $healthyProduct->id,
        'branch_id' => $branch->id,
        'stock' => 50,
        'min_stock' => 10,
    ]);

    $this->get(route('purchases.create', [
        'from_low_stock' => '1',
        'branch_id' => $branch->id,
        'supplier_id' => $supplierA->id,
    ]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('purchases/create')
            ->where('defaultBranchId', $branch->id)
            ->where('defaultSupplierId', $supplierA->id)
            ->where('fromLowStock', true)
            ->has('prefilledItems', 1)
            ->where('prefilledItems.0.product_id', $lowProduct->id)
            ->where('prefilledItems.0.quantity', 18)
            ->where('prefilledItems.0.unit_cost', '450.00')
        );

    $this->get(route('product-stock.index', ['branch_id' => $branch->id]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('lowStockGroups', 2)
        );
});

test('products search supports supplier filter and returns cost', function () {
    $supplierA = Supplier::factory()->create();
    $supplierB = Supplier::factory()->create();

    $productA = Product::factory()->create([
        'name' => 'Clavo Acero',
        'supplier_id' => $supplierA->id,
        'cost' => 75.50,
        'is_active' => true,
    ]);
    Product::factory()->create([
        'name' => 'Clavo Bronce',
        'supplier_id' => $supplierB->id,
        'cost' => 99.00,
        'is_active' => true,
    ]);

    $this->getJson(route('products.search', [
        'q' => 'Clavo',
        'supplier_id' => $supplierA->id,
    ]))
        ->assertOk()
        ->assertJsonCount(1)
        ->assertJsonPath('0.id', $productA->id)
        ->assertJsonPath('0.cost', '75.50');
});

test('show keeps showing items of deleted products', function () {
    $product = Product::factory()->create(['name' => 'Leche Entera']);
    $item = PurchaseItem::factory()->create(['product_id' => $product->id]);
    $product->delete();

    $this->get(route('purchases.show', $item->purchase_id))
        ->assertInertia(fn ($page) => $page->where('purchase.items.0.product.name', 'Leche Entera'));
});
