<?php

namespace App\Mcp\Prompts;

use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Prompt;
use Laravel\Mcp\Server\Prompts\Argument;

#[Name('import_customers')]
#[Description('Guía paso a paso para normalizar, verificar y cargar clientes de forma masiva y segura.')]
class ImportCustomersPrompt extends Prompt
{
    /**
     * Handle the prompt request.
     */
    public function handle(Request $request): Response
    {
        $sourceNotes = $request->string('source_notes')->trim()->toString();

        $contextSection = $sourceNotes !== ''
            ? "\n\n### Contexto provisto\n- **Fuente de datos:** {$sourceNotes}"
            : '';

        return Response::text(<<<MARKDOWN
            Ayudame a importar o actualizar clientes en Saporo Store siguiendo estrictamente este flujo paso a paso:{$contextSection}

            ### Pasos obligatorios
            1. **Extraer y normalizar los datos:** Leé la información provista y normalizá nombres (sin espacios extra y con capitalización consistente), teléfonos y correos electrónicos (en minúsculas y formato válido).
               - **Nunca inventes ni estimes** datos ilegibles o faltantes; señalalos explícitamente y consultame si algún registro requiere aclaración.
            2. **Verificar clientes existentes:** Usá `search_customers` para comprobar si los clientes ya existen en el sistema y evitar duplicados por variaciones en nombre, teléfono o email.
            3. **Simular la carga masiva:** Ejecutá `bulk_upsert_customers` con `dry_run: true`.
               - Respetá estrictamente el límite de **máximo 100 ítems por llamada**; si el listado supera los 100 clientes, dividilo en bloques consecutivos de hasta 100 registros.
            4. **Revisión y confirmación:** Presentame una tabla clara de revisión separando:
               - Clientes a **crear**
               - Clientes a **actualizar** (indicando los cambios detectados)
               - Registros **sin cambios**, **advertencias** (posibles duplicados) y **errores** de validación
               Pedime confirmación explícita antes de guardar los cambios.
            5. **Aplicar los cambios:** Solo después de mi confirmación explícita, ejecutá `bulk_upsert_customers` con `dry_run: false` y mostrame el resumen final.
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
                description: 'Descripción opcional de la fuente de datos (ej. cuaderno, planilla, lista de contactos).',
                required: false,
            ),
        ];
    }
}
