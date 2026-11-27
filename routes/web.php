<?php

use App\Http\Controllers\Branches\BranchController;
use App\Http\Controllers\Catalog\CategoryController;
use App\Http\Controllers\Catalog\ProductController;
use App\Http\Controllers\Customers\CustomerController;
use App\Http\Controllers\Dashboard\DashboardController;
use App\Http\Controllers\Inventory\ProductStockController;
use App\Http\Controllers\Inventory\StockMovementController;
use App\Http\Controllers\Sales\SaleController;
use App\Http\Controllers\Suppliers\SupplierController;
use App\Http\Controllers\Users\UserController;
use Illuminate\Support\Facades\Route;

Route::inertia('/', 'welcome')->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('dashboard', DashboardController::class)->name('dashboard');

    Route::get('customers/search', [CustomerController::class, 'search'])->name('customers.search');
    Route::resource('customers', CustomerController::class);
    Route::resource('categories', CategoryController::class)->except('show');
    Route::get('products/search', [ProductController::class, 'search'])->name('products.search');
    Route::resource('products', ProductController::class);
    Route::resource('users', UserController::class)->except('show');
    Route::resource('branches', BranchController::class)->except('show');
    Route::resource('suppliers', SupplierController::class)->except('show');
    Route::resource('product-stock', ProductStockController::class)->only(['index', 'create', 'store', 'edit', 'update']);
    Route::resource('sales', SaleController::class);
    Route::resource('stock-movements', StockMovementController::class)->only(['index', 'create', 'store']);
});

require __DIR__.'/settings.php';
