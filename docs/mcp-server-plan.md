# Plan de Implementación: Servidor MCP para Carga Masiva de Datos (`saporo-store`)

> **Objetivo:** Exponer un servidor MCP oficial (`laravel/mcp`) autenticado con **OAuth 2.1 (`laravel/passport`)** que permita a clientes modernos (desde ChatGPT, Claude u otro cliente MCP) —y al propio equipo durante migraciones asistidas— cargar y actualizar datos del negocio de forma masiva, segura y con **$0 de costo en APIs de IA** para la aplicación (enfoque *BYOAI*).

---

## 1. Auditoría de Arquitectura Actual (Aislamiento en Actions)

Se auditaron todos los controladores en `app/Http/Controllers/`, sus `FormRequest`, las políticas en `app/Policies/` y las clases en `app/Actions/`.

### 1.1 Estado actual — Lo que ya está bien aislado
Todos los endpoints de **escritura** ya delegan la lógica de negocio a `app/Actions/*`:
- **Catálogo:** `CreateProductAction`, `UpdateProductAction`, `DeleteProductAction`, `GenerateProductSkuAction`, `CreateCategoryAction`, `UpdateCategoryAction`, `DeleteCategoryAction`, `PreviewBulkPriceUpdateAction`, `ApplyBulkPriceUpdateAction`.
- **Inventario:** `UpsertProductStockAction`, `UpdateProductStockAction`, `ApplyStockMovementAction`, `ProcessSaleStockOutAction`, `ReverseSaleStockOutAction`.
- **Clientes y Proveedores:** `CreateCustomerAction`, `UpdateCustomerAction`, `DeleteCustomerAction`, `CreateSupplierAction`, `UpdateSupplierAction`, `DeleteSupplierAction`.
- **Compras, Ventas, Caja, Sucursales y Usuarios:** todas las operaciones de mutación ya viven en sus respectivas Actions.

> **Referencia existente ideal:** `PreviewBulkPriceUpdateAction` + `ApplyBulkPriceUpdateAction` ya siguen exactamente el patrón que queremos replicar para el resto de operaciones masivas (previsualización sin efectos secundarios + ejecución transaccional con `userId` explícito).

### 1.2 Brechas detectadas que debemos resolver antes de exponer el MCP

1. **Dependencia implícita de `Auth::id()` en 11 Actions (crítico para guard `api` / OAuth):**
   - `ApplyBulkPriceUpdateAction` ya recibe `?int $userId = null`.
   - En cambio, estas Actions llaman directamente a `Auth::id()` (que resuelve el guard por defecto `web` y puede devolver `null` o ser inconsistente bajo `auth:api` o en ejecución CLI/jobs):
     - `app/Actions/Catalog/UpdateProductAction.php`
     - `app/Actions/Inventory/ApplyStockMovementAction.php`
     - `app/Actions/Inventory/ProcessSaleStockOutAction.php`
     - `app/Actions/Inventory/ReverseSaleStockOutAction.php`
     - `app/Actions/Purchases/CreatePurchaseAction.php`
     - `app/Actions/Purchases/ReceivePurchaseAction.php`
     - `app/Actions/Sales/CreateSaleAction.php`
     - `app/Actions/CashRegister/OpenCashRegisterAction.php`
     - `app/Actions/CashRegister/CloseCashRegisterAction.php`
     - `app/Actions/CashRegister/RecordCashMovementAction.php`
     - `app/Actions/CashRegister/RecordSaleCashMovementsAction.php` / `ReverseSaleCashMovementsAction.php`
   - **Acción requerida:** Agregar `?int $userId = null` (con fallback `Auth::id()`) a todas ellas y pasar `$request->user()?->id` tanto desde Controllers como desde MCP Tools.

2. **Lógica de búsqueda/consulta no aislada en Actions:**
   - `ProductController::search()` contiene reglas de prioridad de coincidencia exacta (`barcode` → `sku` → `name`), filtros y carga condicional de stock por sucursal.
   - `CustomerController::search()` contiene la lógica de búsqueda por `name`, `email` y `phone`.
   - `PurchaseController::create()` calcula sugerencias de reposición por bajo stock inline cuando `from_low_stock` es verdadero.
   - **Acción requerida:** Extraer Actions de lectura reutilizables (`SearchProductsAction`, `SearchCustomersAction`, `GetCatalogTaxonomyAction`, `GetProductStockOverviewAction`) y refactorizar los controladores para que llamen a esas mismas Actions.

3. **Falta `CustomerPolicy` y autorización en `CustomerController`:**
   - Todos los demás modelos tienen Policy en `app/Policies/` y `Gate::authorize(...)` en sus controladores.
   - `Customer` no tiene Policy y `StoreCustomerRequest::authorize()` retorna `true`.
   - **Acción requerida:** Crear `app/Policies/CustomerPolicy.php` (definiendo permisos coherentes con `UserRole`) y aplicarla tanto en `CustomerController` / `FormRequest` como en las MCP Tools de clientes.

4. **Faltan Actions de carga masiva (Bulk / Upsert + `dry_run`):**
   - Las Actions actuales operan 1 a 1 (salvo precios masivos).
   - **Acción requerida:** Crear Actions de lote en `app/Actions/*` que **compongan y reutilicen las Actions atómicas existentes** (cero duplicación de lógica de negocio, SKU automático, historial de `PriceChange`, movimientos en `StockMovement`, etc.), agregando validación por fila, detección de duplicados intra-lote y modo `dry_run`.

5. **Validaciones encerradas solo en `FormRequest`:**
   - Reglas de unicidad y dominio (`unique:products,sku`, `unique:products,barcode`, `ProductUnit`, `unique:customers,email`, etc.) viven únicamente en `app/Http/Requests/*`.
   - **Acción requerida:** Centralizar reglas o validadores reutilizables para que las Actions de carga masiva apliquen exactamente las mismas restricciones que los formularios web, reportando errores granulares por fila.

---

## 2. Arquitectura Propuesta del Servidor MCP

```text
Cliente MCP (ChatGPT / Claude / Agente propio)
        │  OAuth 2.1 (PKCE + Dynamic Client Registration)
        ▼
routes/ai.php  ──►  Mcp::oauthRoutes()  (con throttle)
               ──►  Mcp::web('/mcp/store', StoreServer::class)->middleware('auth:api')
        │
        ▼
App\Mcp\Servers\StoreServer  (instructions + tools + prompts)
        │
        ├──► App\Mcp\Tools\*   (Schema + Gate::forUser() + delegación)
        │          │
        │          ▼
        │    app/Actions/*     ◄── También invocados por app/Http/Controllers/*
        │    (Read Actions, Bulk/Dry-Run Actions, Atomic Actions)
        │
        └──► App\Mcp\Prompts\* (Flujos guiados de importación)
```

### Principios de diseño
- **Cero duplicación de lógica:** Las MCP Tools son adaptadores finos (equivalentes a un Controller): validan el input del schema, autorizan con `Gate::forUser($request->user())`, invocan una Action y formatean la respuesta estructurada para el LLM.
- **Seguridad por defecto (`dry_run = true`):** Toda tool de carga masiva tendrá `dry_run` en `true` por defecto. El agente primero simula el lote, le muestra al usuario un resumen claro (qué se crea, qué se actualiza, advertencias y errores) y recién ejecuta con `dry_run: false` tras confirmación explícita.
- **Sin operaciones destructivas en v1:** No exponer tools de borrado (`delete_*`) en la primera versión del MCP.
- **Trazabilidad completa:** Todo cambio de precio, movimiento de stock o compra ejecutado vía MCP queda auditado con el `user_id` del usuario autenticado por OAuth 2.1.

---

## 3. Plan de Implementación por Fases

### Fase 0 — Saneamiento de Actions y Policies (Prerequisito)
- [x] **0.1 Estandarizar `?int $userId = null` en Actions con auditoría de usuario:**
  - Actualizar `UpdateProductAction`, `ApplyStockMovementAction`, `ProcessSaleStockOutAction`, `ReverseSaleStockOutAction`, `CreatePurchaseAction`, `ReceivePurchaseAction`, `CreateSaleAction`, `OpenCashRegisterAction`, `CloseCashRegisterAction`, `RecordCashMovementAction`, `RecordSaleCashMovementsAction`, `ReverseSaleCashMovementsAction`.
  - Actualizar los Controllers correspondientes para pasar `$request->user()?->id`.
- [x] **0.2 Crear `CustomerPolicy`:**
  - Crear `app/Policies/CustomerPolicy.php`.
  - Aplicar `Gate::authorize(...)` en `CustomerController` y autorización en `StoreCustomerRequest` / `UpdateCustomerRequest`.
- [x] **0.3 Extraer Actions de lectura compartidas:**
  - `App\Actions\Catalog\SearchProductsAction` (reemplaza la query inline en `ProductController::search`).
  - `App\Actions\Catalog\GetCatalogTaxonomyAction` (categorías activas, proveedores activos, sucursales activas, unidades `ProductUnit`).
  - `App\Actions\Customers\SearchCustomersAction` (reemplaza la query inline en `CustomerController::search`).
  - `App\Actions\Inventory\GetProductStockOverviewAction` (consulta filtrable de stock por sucursal/bajo stock/búsqueda).
- [x] **0.4 Tests de regresión:**
  - Verificar que toda la suite existente pase sin cambios de comportamiento en la web.

---

### Fase 1 — Instalación de `laravel/mcp` y Autenticación OAuth 2.1 (`laravel/passport`)
- [ ] **1.1 Instalar paquetes:**
  - `composer require laravel/mcp laravel/passport`
  - Ejecutar `php artisan passport:install` y `php artisan passport:keys`.
  - Publicar rutas de IA y vistas OAuth:
    - `php artisan vendor:publish --tag=ai-routes`
    - `php artisan vendor:publish --tag=mcp-views`
- [ ] **1.2 Configurar `User` y guard `api`:**
  - En `app/Models/Users/User.php`: implementar `Laravel\Passport\Contracts\OAuthenticatable` y agregar trait `Laravel\Passport\HasApiTokens`.
  - En `config/auth.php`: agregar guard `'api' => ['driver' => 'passport', 'provider' => 'users']`.
- [ ] **1.3 Registrar rutas MCP y OAuth 2.1:**
  - En `routes/ai.php`:
    - Registrar `Mcp::oauthRoutes()` envuelto en middleware de rate limiting (ej. `throttle:20,1`) para proteger el endpoint de Dynamic Client Registration (DCR) contra abuso.
    - Registrar `Mcp::web('/mcp/store', StoreServer::class)->middleware('auth:api')`.
  - Verificar que `bootstrap/app.php` cargue `routes/ai.php` correctamente (según requiera `laravel/mcp`).
- [ ] **1.4 Crear `App\Mcp\Servers\StoreServer`:**
  - Configurar `$name = 'Saporo Store MCP'`, `$version = '1.0.0'`.
  - Redactar `$instructions` detalladas indicando al agente:
    1. Consultar siempre `get_store_context` al iniciar una sesión de carga.
    2. Ejecutar siempre cargas masivas primero con `dry_run: true`, presentar un resumen al usuario y pedir confirmación explícita antes de ejecutar con `dry_run: false`.
    3. Respetar los límites de tamaño de lote (máximo 100 registros por llamada) dividiendo lotes más grandes en múltiples llamadas.
    4. No inventar precios, costos ni cantidades si son ilegibles en una foto o documento; marcarlos y preguntar al usuario.
- [ ] **1.5 Personalizar vista de consentimiento OAuth (opcional pero recomendado):**
  - Adaptar la vista publicada de consentimiento OAuth para que muestre claramente el nombre de la ferretería y el usuario que está autorizando al asistente de IA.

---

### Fase 2 — Actions de Carga Masiva con `dry_run` (Capa de Dominio)

Todas las Actions de lote devolverán un DTO estructurado estándar (`App\Data\Shared\BulkOperationResultData`):
```php
[
    'dry_run' => bool,
    'summary' => [
        'total' => int,
        'to_create' => int, // o created
        'to_update' => int, // o updated
        'unchanged' => int,
        'errors' => int,
    ],
    'items' => [
        // Por cada fila: index, status (create|update|unchanged|error), match_by, identifier, changes, errors, warnings
    ],
]
```

> **Regla de oro:** Si `dry_run === true`, **no se realiza ninguna escritura en base de datos**. Si `dry_run === false` y existen errores de validación en el lote, por defecto se aborta atómicamente (modo estricto) o se soporta `skip_invalid: bool` según convenga por entidad.

- [ ] **2.1 `App\Actions\Catalog\BulkUpsertCategoriesAction`**
  - Match por `name` (case-insensitive, trim).
  - Internamente reutiliza `CreateCategoryAction` y `UpdateCategoryAction`.
- [ ] **2.2 `App\Actions\Suppliers\BulkUpsertSuppliersAction`**
  - Match por `email` (si viene) o `name` (case-insensitive).
  - Internamente reutiliza `CreateSupplierAction` y `UpdateSupplierAction`.
- [ ] **2.3 `App\Actions\Customers\BulkUpsertCustomersAction`**
  - Match por `email` o `name` (case-insensitive).
  - Internamente reutiliza `CreateCustomerAction` y `UpdateCustomerAction`.
  - Detecta duplicados dentro del mismo lote.
- [ ] **2.4 `App\Actions\Catalog\BulkUpsertProductsAction`**
  - Match en orden de prioridad: `sku` → `barcode` → (opcionalmente `name` exacto si el caller activa `match_by_name`).
  - Permite resolver `category_id` o `category_name` (validando que exista la categoría o reportando qué categorías faltan crear primero) y `supplier_id` o `supplier_name`.
  - Soporta opcionalmente `initial_stock` + `min_stock` + `location` para una `branch_id` dada, delegando en `UpsertProductStockAction` al confirmar.
  - Internamente reutiliza `CreateProductAction` (con autogeneración de SKU) y `UpdateProductAction` (con registro automático en `PriceChange` atribuido al `$userId`).
- [ ] **2.5 `App\Actions\Inventory\BulkUpsertProductStockAction`**
  - Identifica productos por `product_id`, `sku` o `barcode` para una `branch_id`.
  - Internamente reutiliza `UpsertProductStockAction`.
- [ ] **2.6 `App\Actions\Inventory\BulkApplyStockMovementsAction`**
  - Registra entradas o ajustes masivos (`StockMovementType::In` / `Adjustment`) con motivo compartido o por fila.
  - Internamente reutiliza `ApplyStockMovementAction` con `$userId` explícito.
- [ ] **2.7 `App\Actions\Purchases\ImportSupplierPurchaseAction` (opcional en v1 o v1.1)**
  - Permite simular (`dry_run: true`) y crear (`dry_run: false`) una compra completa a partir de una factura/remito de proveedor, resolviendo productos por `sku`/`barcode`/`product_id`, delegando en `CreatePurchaseAction` y opcionalmente `ReceivePurchaseAction` (con `update_product_cost`).
- [ ] **2.8 Tests Pest para todas las Bulk Actions:**
  - Confirmar que `dry_run: true` no muta la DB.
  - Confirmar detección de errores por fila, duplicados intra-lote y atomicidad en `dry_run: false`.
  - Confirmar registro de `user_id` en `PriceChange` y `StockMovement`.

---

### Fase 3 — Implementación de MCP Tools (`app/Mcp/Tools/`)

Cada Tool valida su esquema con `JsonSchema`, autoriza contra las Policies de Laravel (`Gate::forUser($request->user())->authorize(...)`) y delega 100% en las Actions de Fase 0 y Fase 2.

#### 3.1 Tools de Contexto y Lectura (Read-Only)
| Tool | Action subyacente | Policy requerida | Propósito |
| --- | --- | --- | --- |
| `GetStoreContextTool` | `GetCatalogTaxonomyAction` | Usuario autenticado | Devuelve sucursales activas, categorías, proveedores, valores de `ProductUnit`, sucursal por defecto y rol/permisos del usuario. |
| `SearchProductsTool` | `SearchProductsAction` | `ProductPolicy::viewAny` | Busca productos por texto/SKU/barcode/proveedor/categoría con stock opcional por sucursal. Oculta `cost` si no pasa `viewCost`. |
| `SearchCustomersTool` | `SearchCustomersAction` | `CustomerPolicy::viewAny` | Busca clientes por nombre, email o teléfono para evitar duplicados. |
| `GetStockOverviewTool` | `GetProductStockOverviewAction` | `ProductStockPolicy::viewAny` | Consulta stock actual, mínimos, ubicación y alertas de bajo stock por sucursal. |

#### 3.2 Tools de Carga Masiva y Operación (`dry_run: true` por defecto)
| Tool | Action subyacente | Policy requerida | Límite sugerido |
| --- | --- | --- | --- |
| `BulkUpsertCategoriesTool` | `BulkUpsertCategoriesAction` | `CategoryPolicy::create` / `update` | 100 ítems/llamada |
| `BulkUpsertSuppliersTool` | `BulkUpsertSuppliersAction` | `SupplierPolicy::create` / `update` | 100 ítems/llamada |
| `BulkUpsertCustomersTool` | `BulkUpsertCustomersAction` | `CustomerPolicy::create` / `update` | 100 ítems/llamada |
| `BulkUpsertProductsTool` | `BulkUpsertProductsAction` | `ProductPolicy::create` / `update` (+ `ProductStockPolicy::create` si incluye stock) | 100 ítems/llamada |
| `BulkSetStockTool` | `BulkUpsertProductStockAction` | `ProductStockPolicy::create` / `update` | 100 ítems/llamada |
| `BulkAdjustStockTool` | `BulkApplyStockMovementsAction` | `StockMovementPolicy::create` | 100 ítems/llamada |
| `BulkUpdatePricesTool` | `PreviewBulkPriceUpdateAction` (`dry_run: true`) / `ApplyBulkPriceUpdateAction` (`dry_run: false`) | `ProductPolicy::bulkUpdatePrices` | Filtros por categoría/proveedor/IDs |
| `ImportSupplierPurchaseTool` | `ImportSupplierPurchaseAction` (`CreatePurchaseAction` + `ReceivePurchaseAction`) | `PurchasePolicy::create` (+ `receive`) | 1 factura / 100 ítems |

---

### Fase 4 — MCP Prompts (`app/Mcp/Prompts/`)

Prompts reutilizables para que el usuario (o vos en migraciones asistidas) dispare flujos guiados desde ChatGPT/Claude:
- [ ] **4.1 `ImportCatalogPrompt`:** Guía al LLM para extraer productos desde fotos de cuadernos, listas impresas o planillas → llamar a `get_store_context` → proponer/crear categorías y proveedores faltantes → correr `bulk_upsert_products` con `dry_run: true` → mostrar tabla de revisión → pedir confirmación → ejecutar con `dry_run: false`.
- [ ] **4.2 `ImportCustomersPrompt`:** Guía para normalizar nombres, teléfonos y emails desde notas/planillas → verificar existentes con `search_customers` → `bulk_upsert_customers(dry_run: true)` → confirmar → aplicar.
- [ ] **4.3 `ImportSupplierInvoicePrompt`:** Guía para leer una factura/remito de proveedor → identificar proveedor → detectar productos nuevos vs. existentes → crear faltantes → simular y registrar la compra con actualización de stock y costos.

---

### Fase 5 — Testing, Seguridad y Verificación End-to-End

- [ ] **5.1 Tests Pest de MCP (`tests/Feature/Mcp/`):**
  - Autenticación: requests sin token OAuth devuelven `401`.
  - Autorización: usuario con rol no-Admin recibe error de autorización en tools restringidas (`bulk_upsert_products`, `bulk_update_prices`, etc.) y no ve `cost` si no tiene permiso `viewCost`.
  - Flujo `dry_run: true` vs. `dry_run: false` en cada tool masiva.
  - Manejo de `ValidationException`: errores claros que el LLM puede autocorregir.
  - Límite máximo de ítems por lote (rechaza > 100 ítems con mensaje claro indicando que divida en bloques).
- [ ] **5.2 Verificación OAuth 2.1:**
  - Probar discovery endpoints (`.well-known/oauth-protected-resource`, `.well-known/oauth-authorization-server`).
  - Probar conexión real con **MCP Inspector** (`npx @modelcontextprotocol/inspector`) y/o un cliente OAuth 2.1 (ChatGPT / Claude).
- [ ] **5.3 Calidad de código:**
  - Ejecutar `vendor/bin/pint --dirty --format agent`.
  - Ejecutar la suite completa con `php artisan test --compact`.

---

## 4. Orden Recomendado entre Sesiones

1. **Sesión 1:** Fase 0 completa (Actions `$userId`, `CustomerPolicy`, Read Actions + refactor de controllers + tests).
2. **Sesión 2:** Fase 1 completa (`laravel/mcp` + `laravel/passport` + OAuth 2.1 + `StoreServer` + verificación de handshake OAuth).
3. **Sesión 3:** Fase 2 completa (Bulk Actions con `dry_run` + `BulkOperationResultData` + tests).
4. **Sesión 4:** Fase 3 y Fase 4 (MCP Tools + MCP Prompts).
5. **Sesión 5:** Fase 5 (Tests Feature de MCP, pruebas reales con MCP Inspector / cliente IA y ajustes finales).
