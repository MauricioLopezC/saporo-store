<?php

namespace App\Mcp\Servers;

use App\Mcp\Prompts\ImportCatalogPrompt;
use App\Mcp\Prompts\ImportCustomersPrompt;
use App\Mcp\Prompts\ImportSupplierInvoicePrompt;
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
use Laravel\Mcp\Server;
use Laravel\Mcp\Server\Attributes\Instructions;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Version;

#[Name('Saporo Store MCP')]
#[Version('1.0.0')]
#[Instructions(<<<'MARKDOWN'
    Servidor MCP oficial de Saporo Store para consultar el catálogo, clientes e inventario y realizar cargas masivas seguras.

    Reglas obligatorias de operación:
    1. Al iniciar cualquier sesión de consulta o carga masiva, invocá primero `get_store_context` para conocer las sucursales activas, categorías, proveedores, unidades válidas (`ProductUnit`) y los permisos del usuario autenticado.
    2. Ejecutá siempre las herramientas de carga o actualización masiva primero con `dry_run: true`. Presentá al usuario un resumen claro de qué registros se crearán, cuáles se actualizarán, advertencias y errores detectados, y pedí confirmación explícita antes de ejecutar nuevamente con `dry_run: false`.
    3. Respetá estrictamente el límite de tamaño de lote (máximo 100 registros por llamada). Si tenés más de 100 registros, dividilos en bloques consecutivos de hasta 100 ítems.
    4. Nunca inventes ni estimes precios, costos, códigos ni cantidades cuando un dato sea ilegible o falte en una foto, factura o planilla: señalá explícitamente el dato faltante y preguntale al usuario antes de cargarlo.
MARKDOWN)]
class StoreServer extends Server
{
    protected array $tools = [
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
    ];

    protected array $resources = [
        //
    ];

    protected array $prompts = [
        ImportCatalogPrompt::class,
        ImportCustomersPrompt::class,
        ImportSupplierInvoicePrompt::class,
    ];
}
