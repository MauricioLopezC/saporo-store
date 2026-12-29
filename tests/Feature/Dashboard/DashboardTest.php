<?php

use App\Models\Inventory\ProductStock;
use App\Models\Users\User;

test('guests are redirected to the login page', function () {
    $response = $this->get(route('dashboard'));
    $response->assertRedirect(route('login'));
});

test('authenticated users can visit the dashboard', function () {
    $user = User::factory()->create();
    $this->actingAs($user);

    $response = $this->get(route('dashboard'));
    $response->assertOk();
});

test('low stock alerts and their count leave out deleted products', function () {
    $active = ProductStock::factory()->create(['stock' => 1, 'min_stock' => 5]);
    $deleted = ProductStock::factory()->create(['stock' => 1, 'min_stock' => 5]);
    $deleted->product->delete();

    $this->actingAs(User::factory()->create())
        ->get(route('dashboard'))
        ->assertInertia(fn ($page) => $page
            ->has('alertas_stock', 1)
            ->where('alertas_stock.0.product_id', $active->product_id)
            ->where('kpis.stock_bajo_count', 1)
        );
});
