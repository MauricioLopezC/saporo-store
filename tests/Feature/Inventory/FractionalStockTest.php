<?php

use App\Enums\ProductUnit;
use App\Models\Branches\Branch;
use App\Models\CashRegister\CashRegister;
use App\Models\Catalog\Product;
use App\Models\Inventory\ProductStock;
use App\Models\Inventory\StockMovement;
use App\Models\Purchases\Purchase;
use App\Models\Purchases\PurchaseItem;
use App\Models\Sales\Sale;
use App\Models\Users\User;

beforeEach(function () {
    $this->actingAs(User::factory()->admin()->create());
    $this->branch = Branch::factory()->create();
    CashRegister::factory()->create(['branch_id' => $this->branch->id]);
    $this->product = Product::factory()->create(['unit' => ProductUnit::Kilogramo, 'price' => 100]);

    $this->stockOf = fn (Product $product): float => (float) ProductStock::query()
        ->where('product_id', $product->id)
        ->where('branch_id', $this->branch->id)
        ->firstOrFail()
        ->stock;

    $this->sell = fn (float ...$quantities) => $this->post(route('sales.store'), [
        'branch_id' => $this->branch->id,
        'status' => 'COMPLETED',
        'items' => array_map(fn (float $quantity): array => [
            'product_id' => $this->product->id, 'quantity' => $quantity, 'unit_price' => 100,
        ], $quantities),
        'payments' => [
            ['payment_method' => 'CASH', 'amount' => round(array_sum($quantities) * 100, 2)],
        ],
    ]);
});

test('completed sales discount fractional quantities exactly', function () {
    ProductStock::factory()->create(['product_id' => $this->product->id, 'branch_id' => $this->branch->id, 'stock' => 10]);

    foreach (range(1, 3) as $ignored) {
        ($this->sell)(0.4)->assertSessionHasNoErrors();
    }

    expect(($this->stockOf)($this->product))->toBe(8.8);

    $lastMovement = StockMovement::query()->latest('id')->firstOrFail();
    expect((float) $lastMovement->previous_stock)->toBe(9.2)
        ->and((float) $lastMovement->current_stock)->toBe(8.8);
});

test('cancelling a sale returns the fractional quantity', function () {
    ProductStock::factory()->create(['product_id' => $this->product->id, 'branch_id' => $this->branch->id, 'stock' => 10]);
    ($this->sell)(0.4)->assertSessionHasNoErrors();

    $this->put(route('sales.update', Sale::query()->firstOrFail()), ['status' => 'CANCELLED'])
        ->assertSessionHasNoErrors();

    expect(($this->stockOf)($this->product))->toBe(10.0);
});

test('a sale can use up all the stock split across several lines', function () {
    ProductStock::factory()->create(['product_id' => $this->product->id, 'branch_id' => $this->branch->id, 'stock' => 0]);
    $this->post(route('stock-movements.store'), [
        'product_id' => $this->product->id, 'branch_id' => $this->branch->id, 'type' => 'IN', 'reason_code' => 'OTHER', 'quantity' => 0.3, 'reason' => 'Carga',
    ])->assertSessionHasNoErrors();

    ($this->sell)(0.1, 0.2)->assertSessionHasNoErrors();

    expect(($this->stockOf)($this->product))->toBe(0.0);
});

test('stock movements record fractional quantities', function (string $type, float $quantity, float $expected) {
    ProductStock::factory()->create(['product_id' => $this->product->id, 'branch_id' => $this->branch->id, 'stock' => 10]);

    $this->post(route('stock-movements.store'), [
        'product_id' => $this->product->id,
        'branch_id' => $this->branch->id,
        'type' => $type,
        'reason_code' => 'OTHER',
        'quantity' => $quantity,
        'reason' => 'Conteo físico',
    ])->assertSessionHasNoErrors()->assertRedirect(route('stock-movements.index'));

    expect(($this->stockOf)($this->product))->toBe($expected)
        ->and((float) StockMovement::query()->firstOrFail()->current_stock)->toBe($expected);
})->with([
    'entry' => ['IN', 0.25, 10.25],
    'negative adjustment' => ['ADJUSTMENT', -0.75, 9.25],
]);

test('receiving a purchase adds fractional quantities', function (?int $initialStock, float $expected) {
    if ($initialStock !== null) {
        ProductStock::factory()->create(['product_id' => $this->product->id, 'branch_id' => $this->branch->id, 'stock' => $initialStock]);
    }
    $purchase = Purchase::factory()->draft()->create(['branch_id' => $this->branch->id]);
    PurchaseItem::factory()->create(['purchase_id' => $purchase->id, 'product_id' => $this->product->id, 'quantity' => 2.5]);

    $this->post(route('purchases.receive', $purchase))->assertRedirect(route('purchases.show', $purchase));

    expect(($this->stockOf)($this->product))->toBe($expected);
})->with([
    'existing stock' => [4, 6.5],
    'first stock record' => [null, 2.5],
]);

test('the stock form accepts decimals for fractional units', function () {
    $this->post(route('product-stock.store'), [
        'product_id' => $this->product->id, 'branch_id' => $this->branch->id, 'stock' => 9.6, 'min_stock' => 1.5,
    ])->assertSessionHasNoErrors();

    $stock = ProductStock::query()->firstOrFail();

    $this->put(route('product-stock.update', $stock), ['min_stock' => 0.5])
        ->assertSessionHasNoErrors();

    expect((float) $stock->refresh()->stock)->toBe(9.6)
        ->and((float) $stock->min_stock)->toBe(0.5);
});

test('units sold whole reject decimals wherever stock is loaded', function () {
    $product = Product::factory()->create(['unit' => ProductUnit::Unidad]);
    $stock = ProductStock::factory()->create(['product_id' => $product->id, 'branch_id' => $this->branch->id, 'stock' => 10]);
    $key = ['product_id' => $product->id, 'branch_id' => $this->branch->id];

    $this->post(route('product-stock.store'), [...$key, 'stock' => 1.5, 'min_stock' => 0.5])
        ->assertSessionHasErrors(['stock', 'min_stock']);
    $this->put(route('product-stock.update', $stock), ['min_stock' => 0.5])
        ->assertSessionHasErrors('min_stock');
    $this->post(route('stock-movements.store'), [...$key, 'type' => 'IN', 'reason_code' => 'OTHER', 'quantity' => 1.5, 'reason' => 'Carga'])
        ->assertSessionHasErrors('quantity');

    $purchase = Purchase::factory()->draft()->create(['branch_id' => $this->branch->id]);
    $purchaseData = [
        'branch_id' => $this->branch->id,
        'supplier_id' => $purchase->supplier_id,
        'items' => [['product_id' => $product->id, 'quantity' => 1.5, 'unit_cost' => 10]],
    ];
    $this->post(route('purchases.store'), $purchaseData)->assertSessionHasErrors('items.0.quantity');
    $this->put(route('purchases.update', $purchase), $purchaseData)->assertSessionHasErrors('items.0.quantity');

    expect(($this->stockOf)($product))->toBe(10.0);
});
