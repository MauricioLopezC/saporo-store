<?php

use App\Enums\PurchaseStatus;
use App\Enums\SaleStatus;
use App\Models\Branches\Branch;
use App\Models\CashRegister\CashRegister;
use App\Models\Catalog\Category;
use App\Models\Catalog\Product;
use App\Models\Customers\Customer;
use App\Models\Inventory\ProductStock;
use App\Models\Purchases\Purchase;
use App\Models\Purchases\PurchaseItem;
use App\Models\Sales\Sale;
use App\Models\Suppliers\Supplier;
use App\Models\Users\User;

test('shared inertia auth.can reflects admin and employee permissions', function () {
    $admin = User::factory()->admin()->create();
    $employee = User::factory()->create();

    $this->actingAs($admin)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('auth.can.viewProductCost', true)
            ->where('auth.can.manageProducts', true)
            ->where('auth.can.bulkUpdatePrices', true)
            ->where('auth.can.manageCategories', true)
            ->where('auth.can.manageSuppliers', true)
            ->where('auth.can.manageBranches', true)
            ->where('auth.can.manageUsers', true)
            ->where('auth.can.managePurchases', true)
            ->where('auth.can.manageProductStock', true)
            ->where('auth.can.createStockMovements', true)
            ->where('auth.can.adjustStock', true)
            ->where('auth.can.createStockTransfers', true)
            ->where('auth.can.cancelOrDeleteCompletedSales', true)
            ->where('auth.can.closeCashRegister', true)
        );

    $this->actingAs($employee)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('auth.can.viewProductCost', false)
            ->where('auth.can.manageProducts', false)
            ->where('auth.can.bulkUpdatePrices', false)
            ->where('auth.can.manageCategories', false)
            ->where('auth.can.manageSuppliers', false)
            ->where('auth.can.manageBranches', false)
            ->where('auth.can.manageUsers', false)
            ->where('auth.can.managePurchases', false)
            ->where('auth.can.manageProductStock', false)
            ->where('auth.can.createStockMovements', true)
            ->where('auth.can.adjustStock', false)
            ->where('auth.can.createStockTransfers', true)
            ->where('auth.can.cancelOrDeleteCompletedSales', false)
            ->where('auth.can.closeCashRegister', false)
        );
});

test('employee receives 403 on users, branches, suppliers, and purchases endpoints', function () {
    $employee = User::factory()->create();
    $otherUser = User::factory()->create();
    $branch = Branch::factory()->create();
    $supplier = Supplier::factory()->create();
    $purchase = Purchase::factory()->create([
        'branch_id' => $branch->id,
        'supplier_id' => $supplier->id,
        'status' => PurchaseStatus::Draft,
    ]);

    $this->actingAs($employee);

    // Users
    $this->get(route('users.index'))->assertForbidden();
    $this->get(route('users.create'))->assertForbidden();
    $this->post(route('users.store'), [])->assertForbidden();
    $this->get(route('users.edit', $otherUser))->assertForbidden();
    $this->put(route('users.update', $otherUser), [])->assertForbidden();
    $this->delete(route('users.destroy', $otherUser))->assertForbidden();

    // Branches
    $this->get(route('branches.index'))->assertForbidden();
    $this->get(route('branches.create'))->assertForbidden();
    $this->post(route('branches.store'), [])->assertForbidden();
    $this->get(route('branches.edit', $branch))->assertForbidden();
    $this->put(route('branches.update', $branch), [])->assertForbidden();
    $this->delete(route('branches.destroy', $branch))->assertForbidden();

    // Suppliers
    $this->get(route('suppliers.index'))->assertForbidden();
    $this->get(route('suppliers.create'))->assertForbidden();
    $this->post(route('suppliers.store'), [])->assertForbidden();
    $this->get(route('suppliers.edit', $supplier))->assertForbidden();
    $this->put(route('suppliers.update', $supplier), [])->assertForbidden();
    $this->delete(route('suppliers.destroy', $supplier))->assertForbidden();

    // Purchases
    $this->get(route('purchases.index'))->assertForbidden();
    $this->get(route('purchases.create'))->assertForbidden();
    $this->post(route('purchases.store'), [])->assertForbidden();
    $this->get(route('purchases.show', $purchase))->assertForbidden();
    $this->get(route('purchases.edit', $purchase))->assertForbidden();
    $this->put(route('purchases.update', $purchase), [])->assertForbidden();
    $this->delete(route('purchases.destroy', $purchase))->assertForbidden();
    $this->post(route('purchases.order', $purchase))->assertForbidden();
    $this->post(route('purchases.receive', $purchase), [])->assertForbidden();
});

test('employee receives 403 on catalog CUD, inventory mutations, completed sale edits/deletes, and cash register close', function () {
    $employee = User::factory()->create();
    $category = Category::factory()->create();
    $product = Product::factory()->create(['category_id' => $category->id]);
    $branch = Branch::factory()->create();
    $stock = ProductStock::factory()->create([
        'product_id' => $product->id,
        'branch_id' => $branch->id,
        'stock' => 10,
    ]);
    $completedSale = Sale::factory()->create([
        'branch_id' => $branch->id,
        'status' => SaleStatus::Completed,
    ]);
    $cancelledSale = Sale::factory()->create([
        'branch_id' => $branch->id,
        'status' => SaleStatus::Cancelled,
    ]);
    $cashRegister = CashRegister::factory()->create([
        'branch_id' => $branch->id,
    ]);

    $this->actingAs($employee);

    // Categories CUD
    $this->get(route('categories.create'))->assertForbidden();
    $this->post(route('categories.store'), [])->assertForbidden();
    $this->get(route('categories.edit', $category))->assertForbidden();
    $this->put(route('categories.update', $category), [])->assertForbidden();
    $this->delete(route('categories.destroy', $category))->assertForbidden();

    // Products CUD
    $this->get(route('products.create'))->assertForbidden();
    $this->post(route('products.store'), [])->assertForbidden();
    $this->get(route('products.edit', $product))->assertForbidden();
    $this->put(route('products.update', $product), [])->assertForbidden();
    $this->delete(route('products.destroy', $product))->assertForbidden();

    // Product stock C/U
    $this->get(route('product-stock.create'))->assertForbidden();
    $this->post(route('product-stock.store'), [])->assertForbidden();
    $this->get(route('product-stock.edit', $stock))->assertForbidden();
    $this->put(route('product-stock.update', $stock), [])->assertForbidden();

    // Stock movements ADJUSTMENT is admin-only
    $this->post(route('stock-movements.store'), [
        'product_id' => $product->id,
        'branch_id' => $branch->id,
        'type' => 'ADJUSTMENT',
        'reason_code' => 'PHYSICAL_COUNT',
        'quantity' => 1,
    ])->assertForbidden();

    // Sales edit/update/delete on completed and cancelled sales
    $this->get(route('sales.edit', $completedSale))->assertForbidden();
    $this->put(route('sales.update', $completedSale), [
        'status' => SaleStatus::Cancelled->value,
    ])->assertForbidden();
    $this->delete(route('sales.destroy', $completedSale))->assertForbidden();

    $this->get(route('sales.edit', $cancelledSale))->assertForbidden();
    $this->put(route('sales.update', $cancelledSale), [
        'status' => SaleStatus::Cancelled->value,
    ])->assertForbidden();
    $this->delete(route('sales.destroy', $cancelledSale))->assertForbidden();

    // Cash register close
    $this->post(route('cash-registers.close', $cashRegister), [
        'actual_closing_amount' => 500,
    ])->assertForbidden();

    // Bulk price updates
    $this->get(route('products.bulk-prices.index'))->assertForbidden();
    $this->postJson(route('products.bulk-prices.preview'), [
        'category_id' => $category->id,
        'percentage' => 10,
        'apply_to' => 'price',
        'rounding' => 'none',
    ])->assertForbidden();
    $this->post(route('products.bulk-prices.store'), [
        'category_id' => $category->id,
        'percentage' => 10,
        'apply_to' => 'price',
        'rounding' => 'none',
    ])->assertForbidden();
});

test('admin is allowed on all restricted endpoints', function () {
    $admin = User::factory()->admin()->create();
    $otherUser = User::factory()->create();
    $branch = Branch::factory()->create();
    $supplier = Supplier::factory()->create();
    $category = Category::factory()->create();
    $product = Product::factory()->create([
        'category_id' => $category->id,
        'supplier_id' => $supplier->id,
        'price' => '250.00',
        'cost' => '120.00',
    ]);
    $stock = ProductStock::factory()->create([
        'product_id' => $product->id,
        'branch_id' => $branch->id,
        'stock' => 10,
    ]);
    $purchase = Purchase::factory()->create([
        'branch_id' => $branch->id,
        'supplier_id' => $supplier->id,
        'status' => PurchaseStatus::Draft,
    ]);
    PurchaseItem::factory()->create([
        'purchase_id' => $purchase->id,
        'product_id' => $product->id,
        'quantity' => 5,
        'unit_cost' => 100,
        'subtotal' => 500,
    ]);
    $completedSale = Sale::factory()->create([
        'branch_id' => $branch->id,
        'status' => SaleStatus::Completed,
    ]);
    $cashRegister = CashRegister::factory()->create([
        'branch_id' => $branch->id,
        'opening_amount' => 500,
    ]);

    $this->actingAs($admin);

    $this->get(route('users.index'))->assertOk();
    $this->get(route('users.create'))->assertOk();
    $this->get(route('users.edit', $otherUser))->assertOk();
    $this->delete(route('users.destroy', $admin))->assertForbidden();

    $this->get(route('branches.index'))->assertOk();
    $this->get(route('branches.create'))->assertOk();
    $this->get(route('branches.edit', $branch))->assertOk();

    $this->get(route('suppliers.index'))->assertOk();
    $this->get(route('suppliers.create'))->assertOk();
    $this->get(route('suppliers.edit', $supplier))->assertOk();

    $this->get(route('purchases.index'))->assertOk();
    $this->get(route('purchases.create'))->assertOk();
    $this->get(route('purchases.show', $purchase))->assertOk();
    $this->get(route('purchases.edit', $purchase))->assertOk();
    $this->post(route('purchases.order', $purchase))->assertRedirect();
    $this->post(route('purchases.receive', $purchase), [
        'update_product_cost' => false,
    ])->assertRedirect();

    $this->get(route('categories.create'))->assertOk();
    $this->get(route('categories.edit', $category))->assertOk();

    $this->get(route('products.create'))->assertOk();
    $this->get(route('products.edit', $product))->assertOk();
    $this->get(route('products.bulk-prices.index'))->assertOk();

    // Admin sees product cost in Inertia props & search JSON
    $this->get(route('products.show', $product))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('product.cost', '120.00')
        );
    $this->getJson(route('products.search', ['q' => $product->sku]))
        ->assertOk()
        ->assertJsonPath('0.cost', '120.00');

    $this->get(route('product-stock.create'))->assertOk();
    $this->get(route('product-stock.edit', $stock))->assertOk();

    $this->get(route('stock-movements.create'))->assertOk();

    $this->get(route('sales.edit', $completedSale))->assertOk();
    $this->put(route('sales.update', $completedSale), [
        'status' => SaleStatus::Cancelled->value,
    ])->assertRedirect();
    $this->delete(route('sales.destroy', $completedSale))->assertForbidden();

    $this->post(route('cash-registers.close', $cashRegister), [
        'actual_closing_amount' => 500,
    ])->assertRedirect();
});

test('employee can operate POS flows and does not see product cost', function () {
    $employee = User::factory()->create();
    $branch = Branch::factory()->create();
    $category = Category::factory()->create();
    $product = Product::factory()->create([
        'category_id' => $category->id,
        'price' => '300.00',
        'cost' => '150.00',
        'is_active' => true,
    ]);
    ProductStock::factory()->create([
        'product_id' => $product->id,
        'branch_id' => $branch->id,
        'stock' => 20,
    ]);
    $customer = Customer::factory()->create();

    $this->actingAs($employee);

    // Dashboard & Customers
    $this->get(route('dashboard'))->assertOk();
    $this->get(route('customers.index'))->assertOk();
    $this->get(route('customers.show', $customer))->assertOk();

    // Products (cost must be hidden as null)
    $this->get(route('products.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('products.data.0.cost', null)
        );

    $this->get(route('products.show', $product))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('product.cost', null)
        );

    $this->getJson(route('products.search', ['q' => $product->sku]))
        ->assertOk()
        ->assertJsonPath('0.cost', null);

    // Read-only views for categories, stock, movements
    $this->get(route('categories.index'))->assertOk();
    $this->get(route('product-stock.index'))->assertOk();
    $this->get(route('stock-movements.index'))->assertOk();

    // Cash register: index, open, show, manual movement
    $this->get(route('cash-registers.index'))->assertOk();
    $this->post(route('cash-registers.store'), [
        'branch_id' => $branch->id,
        'opening_amount' => 1000,
    ])->assertRedirect();

    $register = CashRegister::query()->open()->forBranch($branch->id)->firstOrFail();
    $this->get(route('cash-registers.show', $register))->assertOk();
    $this->post(route('cash-registers.movements.store', $register), [
        'type' => 'EXPENSE',
        'payment_method' => 'CASH',
        'amount' => 50,
        'description' => 'Compra de bolsas',
    ])->assertRedirect();

    // Sales: index, create, store pending, show, edit pending, update pending, delete pending
    $this->get(route('sales.index'))->assertOk();
    $this->get(route('sales.create'))->assertOk();
    $this->post(route('sales.store'), [
        'branch_id' => $branch->id,
        'customer_id' => $customer->id,
        'status' => SaleStatus::Pending->value,
        'discount' => 0,
        'tax' => 0,
        'items' => [
            ['product_id' => $product->id, 'quantity' => 1, 'unit_price' => 300, 'discount' => 0],
        ],
    ])->assertRedirect();

    $pendingSale = Sale::query()->latest('id')->firstOrFail();
    $this->get(route('sales.show', $pendingSale))->assertOk();
    $this->get(route('sales.edit', $pendingSale))->assertOk();
    $this->put(route('sales.update', $pendingSale), [
        'status' => SaleStatus::Pending->value,
        'notes' => 'Nota actualizada por empleado',
    ])->assertRedirect();
    $this->delete(route('sales.destroy', $pendingSale))->assertRedirect();
});
