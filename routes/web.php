<?php

use App\Http\Controllers\Branches\BranchController;
use App\Http\Controllers\CashRegister\CashRegisterController;
use App\Http\Controllers\Catalog\BulkPriceUpdateController;
use App\Http\Controllers\Catalog\CategoryController;
use App\Http\Controllers\Catalog\ProductController;
use App\Http\Controllers\Customers\CustomerController;
use App\Http\Controllers\Dashboard\DashboardController;
use App\Http\Controllers\Inventory\ProductStockController;
use App\Http\Controllers\Inventory\StockMovementController;
use App\Http\Controllers\Inventory\StockTransferController;
use App\Http\Controllers\Purchases\PurchaseController;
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
    Route::get('products/bulk-prices', [BulkPriceUpdateController::class, 'index'])->name('products.bulk-prices.index');
    Route::post('products/bulk-prices/preview', [BulkPriceUpdateController::class, 'preview'])->name('products.bulk-prices.preview');
    Route::post('products/bulk-prices', [BulkPriceUpdateController::class, 'store'])->name('products.bulk-prices.store');
    Route::resource('products', ProductController::class);
    Route::resource('users', UserController::class)->except('show');
    Route::resource('branches', BranchController::class)->except('show');
    Route::resource('suppliers', SupplierController::class)->except('show');
    Route::resource('purchases', PurchaseController::class);
    Route::post('purchases/{purchase}/order', [PurchaseController::class, 'order'])->name('purchases.order');
    Route::post('purchases/{purchase}/receive', [PurchaseController::class, 'receive'])->name('purchases.receive');
    Route::resource('product-stock', ProductStockController::class)->only(['index', 'create', 'store', 'edit', 'update']);
    Route::resource('sales', SaleController::class);
    Route::get('cash-registers', [CashRegisterController::class, 'index'])->name('cash-registers.index');
    Route::post('cash-registers', [CashRegisterController::class, 'store'])->name('cash-registers.store');
    Route::get('cash-registers/{cashRegister}', [CashRegisterController::class, 'show'])->name('cash-registers.show');
    Route::post('cash-registers/{cashRegister}/movements', [CashRegisterController::class, 'storeMovement'])->name('cash-registers.movements.store');
    Route::post('cash-registers/{cashRegister}/close', [CashRegisterController::class, 'close'])->name('cash-registers.close');
    Route::resource('stock-movements', StockMovementController::class)->only(['index', 'create', 'store']);
    Route::resource('stock-transfers', StockTransferController::class)->only(['index', 'create', 'store', 'show']);
});

require __DIR__.'/settings.php';
