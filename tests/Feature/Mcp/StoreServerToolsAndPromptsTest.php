<?php

use App\Mcp\Prompts\ImportCatalogPrompt;
use App\Mcp\Prompts\ImportCustomersPrompt;
use App\Mcp\Prompts\ImportSupplierInvoicePrompt;
use App\Mcp\Servers\StoreServer;
use App\Mcp\Tools\BulkAdjustStockTool;
use App\Mcp\Tools\BulkSetStockTool;
use App\Mcp\Tools\BulkUpdatePricesTool;
use App\Mcp\Tools\BulkUpsertCategoriesTool;
use App\Mcp\Tools\BulkUpsertCustomersTool;
use App\Mcp\Tools\BulkUpsertProductsTool;
use App\Mcp\Tools\BulkUpsertSuppliersTool;
use App\Mcp\Tools\GetStockOverviewTool;
use App\Mcp\Tools\GetStoreContextTool;
use App\Mcp\Tools\ImportSupplierPurchaseTool;
use App\Mcp\Tools\SearchCustomersTool;
use App\Mcp\Tools\SearchProductsTool;
use App\Models\Branches\Branch;
use App\Models\Catalog\Category;
use App\Models\Catalog\PriceChange;
use App\Models\Catalog\Product;
use App\Models\Customers\Customer;
use App\Models\Inventory\ProductStock;
use App\Models\Inventory\StockMovement;
use App\Models\Purchases\Purchase;
use App\Models\Suppliers\Supplier;
use App\Models\Users\User;

test('store server registers all 12 tools and 3 prompts', function (): void {
    $admin = User::factory()->admin()->create();

    StoreServer::actingAs($admin)->tools()->assertRegistered([
        GetStoreContextTool::class,
        SearchProductsTool::class,
        SearchCustomersTool::class,
        GetStockOverviewTool::class,
        BulkUpsertCategoriesTool::class,
        BulkUpsertSuppliersTool::class,
        BulkUpsertCustomersTool::class,
        BulkUpsertProductsTool::class,
        BulkSetStockTool::class,
        BulkAdjustStockTool::class,
        BulkUpdatePricesTool::class,
        ImportSupplierPurchaseTool::class,
    ]);

    StoreServer::actingAs($admin)->prompts()->assertRegistered([
        ImportCatalogPrompt::class,
        ImportCustomersPrompt::class,
        ImportSupplierInvoicePrompt::class,
    ]);
});

test('get_store_context returns taxonomy and role-specific permissions', function (): void {
    $branch = Branch::factory()->create(['name' => 'Sucursal Centro', 'is_active' => true]);
    Category::factory()->create(['name' => 'Herramientas', 'is_active' => true]);
    Supplier::factory()->create(['name' => 'Ferretería Mayorista', 'is_active' => true]);

    $admin = User::factory()->admin()->create(['default_branch_id' => $branch->id]);
    $employee = User::factory()->employee()->create(['default_branch_id' => $branch->id]);

    $adminResponse = StoreServer::actingAs($admin)->tool(GetStoreContextTool::class);
    $adminResponse->assertOk()
        ->assertSee('Sucursal Centro')
        ->assertSee('Herramientas')
        ->assertSee('Ferretería Mayorista')
        ->assertSee('"can_view_cost":true')
        ->assertSee('"can_manage_products":true');

    $employeeResponse = StoreServer::actingAs($employee)->tool(GetStoreContextTool::class);
    $employeeResponse->assertOk()
        ->assertSee('"can_view_cost":false')
        ->assertSee('"can_manage_products":false');
});

test('search_products exposes cost to admin and hides cost from employee', function (): void {
    $product = Product::factory()->create([
        'name' => 'Martillo Carpintero 16oz',
        'sku' => 'MART-001',
        'price' => '15000.00',
        'cost' => '8750.00',
        'is_active' => true,
    ]);

    $admin = User::factory()->admin()->create();
    $employee = User::factory()->employee()->create();

    StoreServer::actingAs($admin)
        ->tool(SearchProductsTool::class, ['q' => $product->sku])
        ->assertOk()
        ->assertSee('Martillo Carpintero 16oz')
        ->assertSee('8750.00');

    StoreServer::actingAs($employee)
        ->tool(SearchProductsTool::class, ['q' => $product->sku])
        ->assertOk()
        ->assertSee('Martillo Carpintero 16oz')
        ->assertDontSee('8750.00')
        ->assertDontSee('"cost"');
});

test('employee is denied access to admin-only bulk tools', function (): void {
    $employee = User::factory()->employee()->create();
    $branch = Branch::factory()->create();
    $category = Category::factory()->create();
    $supplier = Supplier::factory()->create();
    $product = Product::factory()->create();

    StoreServer::actingAs($employee)
        ->tool(BulkUpsertCategoriesTool::class, [
            'items' => [['name' => 'Pinturas']],
        ])
        ->assertHasErrors();

    StoreServer::actingAs($employee)
        ->tool(BulkUpsertSuppliersTool::class, [
            'items' => [['name' => 'Nuevo Proveedor']],
        ])
        ->assertHasErrors();

    StoreServer::actingAs($employee)
        ->tool(BulkUpsertProductsTool::class, [
            'items' => [['name' => 'Tornillo', 'price' => 100]],
        ])
        ->assertHasErrors();

    StoreServer::actingAs($employee)
        ->tool(BulkUpdatePricesTool::class, [
            'percentage' => 10,
            'target' => 'price',
            'category_id' => $category->id,
        ])
        ->assertHasErrors();

    StoreServer::actingAs($employee)
        ->tool(BulkSetStockTool::class, [
            'branch_id' => $branch->id,
            'items' => [['product_id' => $product->id, 'quantity' => 5]],
        ])
        ->assertHasErrors();

    StoreServer::actingAs($employee)
        ->tool(BulkAdjustStockTool::class, [
            'branch_id' => $branch->id,
            'items' => [['product_id' => $product->id, 'quantity' => 5, 'type' => 'in']],
            'default_reason' => 'Ajuste',
        ])
        ->assertHasErrors();

    StoreServer::actingAs($employee)
        ->tool(ImportSupplierPurchaseTool::class, [
            'branch_id' => $branch->id,
            'supplier_id' => $supplier->id,
            'items' => [['product_id' => $product->id, 'quantity' => 2, 'unit_cost' => 100]],
        ])
        ->assertHasErrors();
});

test('bulk tools respect dry_run default and persist on dry_run false with user attribution', function (): void {
    $admin = User::factory()->admin()->create();
    $branch = Branch::factory()->create();
    $category = Category::factory()->create(['name' => 'Electricidad']);
    $supplier = Supplier::factory()->create(['name' => 'Distribuidora Sur']);

    // 1. Categories: dry_run true (default) then false
    StoreServer::actingAs($admin)
        ->tool(BulkUpsertCategoriesTool::class, [
            'items' => [['name' => 'Plomería']],
        ])
        ->assertOk()
        ->assertSee('"dry_run":true')
        ->assertSee('"to_create":1');

    expect(Category::where('name', 'Plomería')->exists())->toBeFalse();

    StoreServer::actingAs($admin)
        ->tool(BulkUpsertCategoriesTool::class, [
            'dry_run' => false,
            'items' => [['name' => 'Plomería']],
        ])
        ->assertOk()
        ->assertSee('"dry_run":false')
        ->assertSee('"created":1');

    expect(Category::where('name', 'Plomería')->exists())->toBeTrue();

    // 2. Customers: dry_run false + search_customers
    StoreServer::actingAs($admin)
        ->tool(BulkUpsertCustomersTool::class, [
            'dry_run' => false,
            'items' => [
                ['name' => 'Juan Pérez', 'email' => 'juan@example.com', 'phone' => '1122334455'],
            ],
        ])
        ->assertOk()
        ->assertSee('"created":1');

    StoreServer::actingAs($admin)
        ->tool(SearchCustomersTool::class, ['q' => 'juan@example.com'])
        ->assertOk()
        ->assertSee('Juan Pérez');

    expect(Customer::where('email', 'juan@example.com')->exists())->toBeTrue();

    // 3. Products with initial stock + subsequent price update attributed to admin
    StoreServer::actingAs($admin)
        ->tool(BulkUpsertProductsTool::class, [
            'dry_run' => false,
            'branch_id' => $branch->id,
            'items' => [
                [
                    'sku' => 'CAB-100',
                    'name' => 'Cable Unipolar 2.5mm',
                    'category_name' => $category->name,
                    'supplier_name' => $supplier->name,
                    'price' => 1200,
                    'cost' => 800,
                    'unit' => 'm',
                    'initial_stock' => 50,
                    'min_stock' => 10,
                ],
            ],
        ])
        ->assertOk()
        ->assertSee('"created":1');

    $product = Product::where('sku', 'CAB-100')->firstOrFail();

    StoreServer::actingAs($admin)
        ->tool(GetStockOverviewTool::class, ['branch_id' => $branch->id, 'search' => 'CAB-100'])
        ->assertOk()
        ->assertSee('CAB-100');

    // Update price via BulkUpdatePricesTool and verify PriceChange attribution
    StoreServer::actingAs($admin)
        ->tool(BulkUpdatePricesTool::class, [
            'dry_run' => false,
            'percentage' => 10,
            'target' => 'price',
            'product_ids' => [$product->id],
            'reason' => 'Aumento proveedor MCP',
        ])
        ->assertOk()
        ->assertSee('"updated_count":1');

    expect(PriceChange::where('product_id', $product->id)->where('user_id', $admin->id)->exists())->toBeTrue();

    // Adjust stock via BulkAdjustStockTool and verify StockMovement attribution
    StoreServer::actingAs($admin)
        ->tool(BulkAdjustStockTool::class, [
            'dry_run' => false,
            'branch_id' => $branch->id,
            'default_reason' => 'Ingreso MCP',
            'items' => [
                ['sku' => 'CAB-100', 'type' => 'in', 'quantity' => 25],
            ],
        ])
        ->assertOk()
        ->assertSee('"created":1');

    expect(StockMovement::where('product_id', $product->id)->where('user_id', $admin->id)->exists())->toBeTrue();
    expect((float) ProductStock::where('product_id', $product->id)->where('branch_id', $branch->id)->value('stock'))->toBe(75.0);

    // Import supplier purchase immediately received
    StoreServer::actingAs($admin)
        ->tool(ImportSupplierPurchaseTool::class, [
            'dry_run' => false,
            'branch_id' => $branch->id,
            'supplier_id' => $supplier->id,
            'receive_immediately' => true,
            'update_product_cost' => true,
            'items' => [
                ['sku' => 'CAB-100', 'quantity' => 10, 'unit_cost' => 900],
            ],
        ])
        ->assertOk()
        ->assertSee('"created":1');

    expect(Purchase::where('user_id', $admin->id)->count())->toBe(1);
});

test('bulk tools reject batches exceeding 100 items with a clear error message', function (): void {
    $admin = User::factory()->admin()->create();

    $tooManyItems = array_map(
        fn (int $i): array => ['name' => "Categoría {$i}"],
        range(1, 101),
    );

    StoreServer::actingAs($admin)
        ->tool(BulkUpsertCategoriesTool::class, [
            'items' => $tooManyItems,
        ])
        ->assertHasErrors()
        ->assertSee('100');
});

test('mcp prompts render guided Spanish workflows', function (): void {
    $admin = User::factory()->admin()->create();

    StoreServer::actingAs($admin)
        ->prompt(ImportCatalogPrompt::class, [
            'source_notes' => 'Foto de cuaderno',
            'branch_name' => 'Sucursal Centro',
        ])
        ->assertOk()
        ->assertSee('get_store_context')
        ->assertSee('bulk_upsert_products')
        ->assertSee('dry_run: true');

    StoreServer::actingAs($admin)
        ->prompt(ImportCustomersPrompt::class, [
            'source_notes' => 'Planilla de clientes',
        ])
        ->assertOk()
        ->assertSee('search_customers')
        ->assertSee('bulk_upsert_customers');

    StoreServer::actingAs($admin)
        ->prompt(ImportSupplierInvoicePrompt::class, [
            'supplier_name' => 'Ferretería Mayorista',
            'branch_name' => 'Sucursal Centro',
        ])
        ->assertOk()
        ->assertSee('import_supplier_purchase')
        ->assertSee('receive_immediately');
});
