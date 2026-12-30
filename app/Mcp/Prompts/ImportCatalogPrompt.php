<?php

namespace App\Mcp\Prompts;

use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Prompt;
use Laravel\Mcp\Server\Prompts\Argument;

#[Name('import_catalog')]
#[Description('Guía paso a paso para importar o actualizar productos del catálogo de forma masiva y segura.')]
class ImportCatalogPrompt extends Prompt
{
    /**
     * Handle the prompt request.
     */
    public function handle(Request $request): Response
    {
        $sourceNotes = $request->string('source_notes')->trim()->toString();
        $branchName = $request->string('branch_name')->trim()->toString();

        $contextLines = [];

        if ($sourceNotes !== '') {
            $contextLines[] = "- **Fuente de datos:** {$sourceNotes}";
        }

        if ($branchName !== '') {
            $contextLines[] = "- **Sucursal destino:** {$branchName}";
        }

        $contextSection = $contextLines !== []
            ? "\n\n### Contexto provisto\n".implode("\n", $contextLines)
            : '';

        return Response::text(<<<MARKDOWN
            Ayudame a importar o actualizar productos en el catálogo de Saporo Store siguiendo estrictamente este flujo paso a paso:{$contextSection}

            ### Pasos obligatorios
            1. **Obtener contexto de la tienda:** Invocá primero `get_store_context` para conocer las sucursales activas, categorías existentes, proveedores activos, valores válidos de `ProductUnit` y los permisos del usuario.
            2. **Extraer los productos de la fuente:** Leé cuidadosamente los datos que te proporcione (foto de cuaderno, lista impresa, planilla o texto).
               - **Nunca inventes ni estimes** precios, costos, códigos ni cantidades que sean ilegibles o falten. Marcalos explícitamente como pendientes y consultame antes de incluirlos en la carga.
               - Normalizá nombres, unidades (`ProductUnit`) y códigos cuando corresponda.
            3. **Resolver categorías y proveedores faltantes:** Si detectás categorías o proveedores que todavía no existen en la tienda, proponelos y crealos primero usando `bulk_upsert_categories` y/o `bulk_upsert_suppliers` con `dry_run: true`, pedime confirmación y recién después ejecutalos con `dry_run: false`.
            4. **Simular la carga de productos:** Ejecutá `bulk_upsert_products` con `dry_run: true` (asociando la sucursal destino si corresponde cargar stock inicial, stock mínimo o ubicación).
               - Respetá estrictamente el límite de **máximo 100 ítems por llamada**; si hay más de 100 productos, dividilos en bloques consecutivos de hasta 100 ítems.
            5. **Revisión y confirmación:** Presentame una tabla clara de revisión separando:
               - Productos a **crear**
               - Productos a **actualizar** (indicando los cambios)
               - **Advertencias** y datos dudosos o ilegibles
               - **Errores** de validación por fila
               Pedime confirmación explícita antes de aplicar los cambios.
            6. **Aplicar la carga:** Solo después de mi confirmación explícita, ejecutá `bulk_upsert_products` con `dry_run: false` y mostrame el resumen final.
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
                name: 'source_notes',
                description: 'Descripción opcional de la fuente de datos (ej. foto de cuaderno, lista impresa, planilla).',
                required: false,
            ),
            new Argument(
                name: 'branch_name',
                description: 'Nombre opcional de la sucursal destino para asignar stock inicial o ubicación.',
                required: false,
            ),
        ];
    }
}
