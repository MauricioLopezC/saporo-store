<?php

use App\Actions\CashRegister\CloseCashRegisterAction;
use App\Actions\CashRegister\OpenCashRegisterAction;
use App\Actions\CashRegister\RecordCashMovementAction;
use App\Actions\Catalog\GetCatalogTaxonomyAction;
use App\Actions\Catalog\SearchProductsAction;
use App\Actions\Catalog\UpdateProductAction;
use App\Actions\Customers\SearchCustomersAction;
use App\Actions\Inventory\ApplyStockMovementAction;
use App\Actions\Inventory\GetProductStockOverviewAction;
use App\Actions\Purchases\CreatePurchaseAction;
use App\Actions\Purchases\ReceivePurchaseAction;
use App\Actions\Sales\CreateSaleAction;
use App\Actions\Sales\UpdateSaleAction;
use App\Enums\CashMovementType;
use App\Enums\PaymentMethod;
use App\Enums\ProductUnit;
use App\Enums\PurchaseStatus;
use App\Enums\SaleStatus;
use App\Enums\StockMovementType;
use App\Models\Branches\Branch;
use App\Models\CashRegister\CashMovement;
use App\Models\Catalog\Category;
use App\Models\Catalog\PriceChange;
use App\Models\Catalog\Product;
use App\Models\Customers\Customer;
use App\Models\Inventory\ProductStock;
use App\Models\Inventory\StockMovement;
use App\Models\Suppliers\Supplier;
use App\Models\Users\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;

test('actions record explicit userId when no web session is authenticated', function () {
    $actor = User::factory()->admin()->create();
    $branch = Branch::factory()->create(['is_active' => true]);
    $category = Category::factory()->create(['is_active' => true]);
    $supplier = Supplier::factory()->create(['is_active' => true]);
    $product = Product::factory()->create([
        'category_id' => $category->id,
        'supplier_id' => $supplier->id,
        'price' => '100.00',
        'cost' => '50.00',
    ]);
    ProductStock::factory()->create([
        'product_id' => $product->id,
        'branch_id' => $branch->id,
        'stock' => 10,
        'min_stock' => 2,
    ]);

    expect(Auth::id())->toBeNull();

    // UpdateProductAction with explicit userId and custom reason
    app(UpdateProductAction::class)->handle(
        product: $product,
        data: [
            'name' => $product->name,
            'category_id' => $category->id,
            'price' => 125.00,
            'unit' => $product->unit->value,
        ],
        userId: $actor->id,
        reason: 'Actualización MCP',
    );

    $priceChange = PriceChange::query()->where('product_id', $product->id)->firstOrFail();
    expect($priceChange->user_id)->toBe($actor->id)
        ->and($priceChange->reason)->toBe('Actualización MCP');

    // ApplyStockMovementAction with explicit userId
    $movement = app(ApplyStockMovementAction::class)->handle([
        'product_id' => $product->id,
        'branch_id' => $branch->id,
        'type' => StockMovementType::In->value,
        'quantity' => 5,
        'reason' => 'Ingreso inicial MCP',
    ], $actor->id);

    expect($movement->user_id)->toBe($actor->id);

    // CreatePurchaseAction + ReceivePurchaseAction with explicit userId
    $purchase = app(CreatePurchaseAction::class)->handle([
        'branch_id' => $branch->id,
        'supplier_id' => $supplier->id,
        'status' => PurchaseStatus::Draft->value,
        'items' => [
            ['product_id' => $product->id, 'quantity' => 4, 'unit_cost' => 55.00],
        ],
    ], $actor->id);

    expect($purchase->user_id)->toBe($actor->id);

    app(ReceivePurchaseAction::class)->handle($purchase, ['update_product_cost' => true], $actor->id);

    $purchaseMovement = StockMovement::query()->where('reference_id', $purchase->id)->firstOrFail();
    expect($purchaseMovement->user_id)->toBe($actor->id);

    // CashRegister actions + Sale actions with explicit userId
    $register = app(OpenCashRegisterAction::class)->handle([
        'branch_id' => $branch->id,
        'opening_amount' => 1000,
    ], $actor->id);
    expect($register->opened_by_user_id)->toBe($actor->id);

    $manualCashMovement = app(RecordCashMovementAction::class)->handle($register, [
        'type' => CashMovementType::Income->value,
        'payment_method' => PaymentMethod::Cash->value,
        'amount' => 200,
        'description' => 'Refuerzo de caja',
    ], $actor->id);
    expect($manualCashMovement->user_id)->toBe($actor->id);

    $sale = app(CreateSaleAction::class)->handle([
        'branch_id' => $branch->id,
        'customer_id' => null,
        'status' => SaleStatus::Completed->value,
        'items' => [
            ['product_id' => $product->id, 'quantity' => 2, 'unit_price' => 125.00],
        ],
        'payments' => [
            ['payment_method' => PaymentMethod::Cash->value, 'amount' => 250.00],
        ],
    ], $actor->id);

    expect($sale->user_id)->toBe($actor->id);
    expect(StockMovement::query()->where('reference_id', $sale->id)->value('user_id'))->toBe($actor->id);
    expect(CashMovement::query()->where('sale_id', $sale->id)->value('user_id'))->toBe($actor->id);

    app(UpdateSaleAction::class)->handle($sale, [
        'status' => SaleStatus::Cancelled->value,
    ], $actor->id);
    expect(StockMovement::query()->where('reference_id', $sale->id)->where('type', StockMovementType::In)->value('user_id'))
        ->toBe($actor->id);

    $closedRegister = app(CloseCashRegisterAction::class)->handle($register, [
        'actual_closing_amount' => 1200,
    ], $actor->id);
    expect($closedRegister->closed_by_user_id)->toBe($actor->id);
});

test('customer policy is registered for authenticated users', function () {
    $employee = User::factory()->create();
    $admin = User::factory()->admin()->create();
    $customer = Customer::factory()->create();

    foreach ([$employee, $admin] as $user) {
        expect(Gate::forUser($user)->allows('viewAny', Customer::class))->toBeTrue()
            ->and(Gate::forUser($user)->allows('view', $customer))->toBeTrue()
            ->and(Gate::forUser($user)->allows('create', Customer::class))->toBeTrue()
            ->and(Gate::forUser($user)->allows('update', $customer))->toBeTrue()
            ->and(Gate::forUser($user)->allows('delete', $customer))->toBeTrue();
    }
});

test('shared read actions filter catalog, customers, taxonomy, and stock overview', function () {
    $branch = Branch::factory()->create(['is_active' => true]);
    $inactiveBranch = Branch::factory()->create(['is_active' => false]);
    $category = Category::factory()->create(['is_active' => true]);
    $supplier = Supplier::factory()->create(['is_active' => true]);

    $exactBarcode = Product::factory()->create([
        'name' => 'Martillo Carpintero',
        'sku' => 'MAR-001',
        'barcode' => '779123456',
        'category_id' => $category->id,
        'supplier_id' => $supplier->id,
        'is_active' => true,
    ]);
    $partialMatch = Product::factory()->create([
        'name' => 'Caja 779123456 Tornillos',
        'sku' => 'TOR-001',
        'barcode' => '779999999',
        'category_id' => $category->id,
        'supplier_id' => $supplier->id,
        'is_active' => true,
    ]);

    ProductStock::factory()->create([
        'product_id' => $exactBarcode->id,
        'branch_id' => $branch->id,
        'stock' => 2,
        'min_stock' => 5,
        'location' => 'Pasillo A1',
    ]);
    ProductStock::factory()->create([
        'product_id' => $partialMatch->id,
        'branch_id' => $branch->id,
        'stock' => 50,
        'min_stock' => 5,
        'location' => 'Pasillo B2',
    ]);

    $products = app(SearchProductsAction::class)->handle([
        'q' => '779123456',
        'branch_id' => $branch->id,
    ]);
    expect($products)->toHaveCount(2)
        ->and($products->first()->id)->toBe($exactBarcode->id)
        ->and($products->first()->productStock)->toHaveCount(1);

    $taxonomy = app(GetCatalogTaxonomyAction::class)->handle(activeOnly: true);
    expect($taxonomy['branches']->pluck('id')->all())->toContain($branch->id)
        ->not->toContain($inactiveBranch->id)
        ->and($taxonomy['categories']->pluck('id')->all())->toContain($category->id)
        ->and($taxonomy['suppliers']->pluck('id')->all())->toContain($supplier->id)
        ->and(array_column($taxonomy['units'], 'value'))->toBe(array_column(ProductUnit::cases(), 'value'));

    Customer::factory()->create([
        'name' => 'Ferretero Norte',
        'email' => 'norte@example.com',
        'phone' => '11223344',
        'is_active' => true,
    ]);
    Customer::factory()->create([
        'name' => 'Ferretero Inactivo',
        'email' => 'inactivo@example.com',
        'phone' => '11223344',
        'is_active' => false,
    ]);

    $customers = app(SearchCustomersAction::class)->handle(['q' => '11223344']);
    expect($customers)->toHaveCount(1)
        ->and($customers->first()->name)->toBe('Ferretero Norte');

    $lowStocks = app(GetProductStockOverviewAction::class)->handle([
        'branch_id' => $branch->id,
        'low_stock' => true,
    ]);
    expect($lowStocks)->toHaveCount(1)
        ->and($lowStocks->first()->product_id)->toBe($exactBarcode->id);
});
