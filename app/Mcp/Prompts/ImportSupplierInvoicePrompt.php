<?php

namespace App\Mcp\Prompts;

use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Prompt;
use Laravel\Mcp\Server\Prompts\Argument;

#[Name('import_supplier_invoice')]
#[Description('Guía paso a paso para leer una factura o remito de proveedor, conciliar productos y registrar la compra.')]
class ImportSupplierInvoicePrompt extends Prompt
{
    /**
     * Handle the prompt request.
     */
    public function handle(Request $request): Response
    {
        $supplierName = $request->string('supplier_name')->trim()->toString();
        $branchName = $request->string('branch_name')->trim()->toString();

        $contextLines = [];

        if ($supplierName !== '') {
            $contextLines[] = "- **Proveedor:** {$supplierName}";
        }

        if ($branchName !== '') {
            $contextLines[] = "- **Sucursal destino:** {$branchName}";
        }

        $contextSection = $contextLines !== []
            ? "\n\n### Contexto provisto\n".implode("\n", $contextLines)
            : '';

        return Response::text(<<<MARKDOWN
            Ayudame a importar una factura o remito de proveedor en Saporo Store siguiendo estrictamente este flujo paso a paso:{$contextSection}

            ### Pasos obligatorios
            1. **Obtener contexto de la tienda:** Invocá primero `get_store_context` para conocer las sucursales activas, proveedores, categorías, valores válidos de `ProductUnit` y los permisos del usuario.
            2. **Leer los ítems de la factura o remito:** Extraé fecha, número de comprobante, proveedor, ítems, cantidades, costos unitarios y totales.
               - **Nunca inventes ni estimes** precios, costos ni cantidades ilegibles o ambiguas; señalalas explícitamente y consultame antes de continuar.
            3. **Identificar o crear el proveedor:** Verificá si el proveedor ya existe en el contexto de la tienda. Si no existe, crealo primero usando `bulk_upsert_suppliers` (`dry_run: true`, confirmación y luego `dry_run: false`).
            4. **Emparejar y completar productos:** Buscá cada ítem en el catálogo con `search_products` (por SKU, código de barras o nombre).
               - Si hay productos nuevos que no existen en el catálogo, proponelos y crealos primero con `bulk_upsert_products` (`dry_run: true` → confirmación → `dry_run: false`, respetando el máximo de 100 ítems por llamada).
            5. **Simular la compra:** Ejecutá `import_supplier_purchase` con `dry_run: true` indicando el proveedor, la sucursal destino y todos los ítems conciliados.
            6. **Revisión y confirmación:** Presentame una tabla clara con los ítems, cantidades, costos unitarios, subtotales, total general, advertencias y errores, y pedime confirmación explícita de:
               - Los **totales** y cantidades del comprobante
               - Si debe aplicarse `receive_immediately` (ingresar el stock de inmediato)
               - Si debe aplicarse `update_product_cost` (actualizar el costo de los productos)
            7. **Registrar la compra:** Solo después de mi confirmación explícita, ejecutá `import_supplier_purchase` con `dry_run: false` y mostrame el resumen final.
            MARKDOWN);
    }

    /**
     * Get the prompt's arguments.
     *
     * @return array<int, Argument>
     */
    public function arguments(): array
    {
        return [
            new Argument(
                name: 'supplier_name',
                description: 'Nombre opcional del proveedor correspondiente a la factura o remito.',
                required: false,
            ),
            new Argument(
                name: 'branch_name',
                description: 'Nombre opcional de la sucursal destino donde ingresará la mercadería.',
                required: false,
            ),
        ];
    }
}
