<?php

use App\Models\Inventory\StockMovement;
use App\Models\Users\User;

test('list filters ignore array values', function (string $routeName, array $query) {
    $this->actingAs(User::factory()->admin()->create())
        ->get(route($routeName, $query))
        ->assertOk();
})->with([
    'products' => ['products.index', ['search' => ['a'], 'is_active' => ['1']]],
    'product search' => ['products.search', ['q' => ['a'], 'ids' => ['1']]],
    'customer search' => ['customers.search', ['q' => ['a']]],
    'product stock' => ['product-stock.index', ['search' => ['a']]],
    'purchases' => ['purchases.index', ['search' => ['a'], 'status' => ['DRAFT']]],
    'sales' => ['sales.index', ['status' => ['PENDING']]],
]);

test('stock movements filter by date range and ignore array dates', function () {
    $this->actingAs(User::factory()->admin()->create());
    $old = StockMovement::factory()->create(['created_at' => '2026-01-10 12:00:00']);
    StockMovement::factory()->create(['created_at' => '2026-02-10 12:00:00']);

    $this->get(route('stock-movements.index', ['date_from' => '2026-01-01', 'date_to' => '2026-01-31']))
        ->assertInertia(fn ($page) => $page->has('movements.data', 1)->where('movements.data.0.id', $old->id));

    $this->get(route('stock-movements.index', ['date_from' => ['2026-01-01']]))
        ->assertInertia(fn ($page) => $page->has('movements.data', 2));
});

test('branch creation rejects an array sale prefix', function () {
    $this->actingAs(User::factory()->admin()->create())
        ->post(route('branches.store'), ['name' => 'Centro', 'address' => 'Calle 1', 'sale_prefix' => ['a']])
        ->assertSessionHasErrors('sale_prefix');
});

test('login rejects an array email', function () {
    $this->post(route('login.store'), ['email' => ['a'], 'password' => 'password'])
        ->assertSessionHasErrors('email');
});

test('sale creation rejects items and payments that are not arrays', function () {
    $this->actingAs(User::factory()->admin()->create())
        ->post(route('sales.store'), ['status' => 'COMPLETED', 'items' => ['a'], 'payments' => ['b']])
        ->assertSessionHasErrors(['items.0.product_id', 'payments.0.amount']);
});
