<?php

use App\Models\Catalog\Product;
use App\Models\Customers\Customer;
use App\Models\Users\User;
use Illuminate\Support\Facades\DB;

test('demo:reset seeds the demo data', function () {
    $this->artisan('demo:reset --force')->assertSuccessful();

    expect(User::where('email', config('admin.email'))->exists())->toBeTrue()
        ->and(Product::count())->toBeGreaterThan(0)
        ->and(Customer::count())->toBeGreaterThan(0);
});

test('demo:reset truncates data that is not part of the seeder', function () {
    Customer::factory()->create(['email' => 'stray@example.test']);
    Product::factory()->create(['sku' => 'STRAY-001']);

    $this->artisan('demo:reset --force')->assertSuccessful();

    expect(Customer::where('email', 'stray@example.test')->exists())->toBeFalse()
        ->and(Product::where('sku', 'STRAY-001')->exists())->toBeFalse();
});

test('demo:reset keeps the migrations table intact', function () {
    $migrations = DB::table('migrations')->count();

    $this->artisan('demo:reset --force')->assertSuccessful();

    expect(DB::table('migrations')->count())->toBe($migrations);
});

test('demo:reset is idempotent across repeated runs', function () {
    $this->artisan('demo:reset --force')->assertSuccessful();
    $productCount = Product::count();
    $customerCount = Customer::count();

    $this->artisan('demo:reset --force')->assertSuccessful();

    expect(Product::count())->toBe($productCount)
        ->and(Customer::count())->toBe($customerCount)
        ->and(User::where('email', config('admin.email'))->count())->toBe(1);
});
