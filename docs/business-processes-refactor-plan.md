# Plan de Refactorización de Procesos de Negocio (Inventario, Kárdex, Ventas y Compras)

> **Propósito:** Documento maestro de diagnóstico y plan de implementación por fases para corregir fallos de control interno, auditoría y consistencia en los procesos de negocio de **Saporo Store**.
>
> Está diseñado para ejecutarse de manera incremental en múltiples sesiones de trabajo (por distintos agentes o desarrolladores), manteniendo el sistema estable y con pruebas automatizadas en verde al finalizar cada fase.

---

## 1. Principios de Negocio que Guían este Refactor

1. **El stock nunca se sobrescribe directamente:** `product_stock.stock` es un saldo proyectado (caché transaccional) que **solo** cambia como resultado de un movimiento inmutable en `stock_movements`. Ningún usuario —ni siquiera un administrador ni una herramienta MCP— puede pisar el stock sin dejar rastro de quién, cuándo, cuánto y por qué.
2. **Kárdex auditable y matemáticamente exacto:** Para todo movimiento debe cumplirse `previous_stock + delta = current_stock`. No se permiten recortes silenciosos a cero ni ambigüedad de signos o documentos de origen.
3. **Trazabilidad del documento origen:** Cada movimiento de stock debe poder vincularse de forma inequívoca a su origen (Venta, Compra, Transferencia o Movimiento Manual).
4. **Inmutabilidad de comprobantes cerrados:** Una venta `COMPLETED` o una compra `RECEIVED` no puede alterarse en importes ni eliminarse físicamente; cualquier corrección se realiza mediante anulación/reversión explícita con impacto consistente en stock y caja.
5. **Auditoría consistente de precios y costos:** Cualquier proceso que modifique `price` o `cost` de un producto debe registrar su correspondiente `PriceChange`.

---

## 2. Diagnóstico Actual (Hallazgos en el Código)

### 2.1 Inventario y Stock
| # | Hallazgo | Ubicación en el código | Impacto de negocio |
|---|---|---|---|
| I1 | **Sobrescritura directa de stock sin movimiento:** `store` y `update` de `ProductStock` modifican `stock` directamente sin insertar en `stock_movements`. | `app/Actions/Inventory/UpsertProductStockAction.php`, `UpdateProductStockAction.php`, `app/Http/Controllers/Inventory/ProductStockController.php`, `resources/js/pages/product-stock/create.tsx`, `edit.tsx` | Rompe la trazabilidad y el kárdex; el stock actual deja de cuadrar con el historial. |
| I2 | **Sobrescritura masiva vía MCP:** `bulk_set_stock` usa `BulkUpsertProductStockAction`, pisando el stock en lote sin crear movimientos. | `app/Actions/Inventory/BulkUpsertProductStockAction.php`, `app/Mcp/Tools/BulkSetStockTool.php` | Permite cambios masivos sin auditoría ni usuario responsable. |
| I3 | **No existe salida manual (`OUT`) en UI:** El formulario de movimientos solo ofrece `IN` y `ADJUSTMENT`. Mermas, roturas o desechos obligan a usar `ADJUSTMENT` con número negativo. | `app/Http/Controllers/Inventory/StockMovementController.php`, `app/Http/Requests/Inventory/StoreStockMovementRequest.php`, `resources/js/pages/stock-movements/create.tsx` | Flujo poco intuitivo y mezcla mermas operativas con ajustes de conteo físico. |
| I4 | **No existen transferencias entre sucursales:** No hay operación atómica que descuente en sucursal origen y sume en sucursal destino con un comprobante vinculado. | `app/Enums/StockMovementType.php` | Riesgo de descalce entre sucursales al hacer dos movimientos manuales desconectados. |
| I5 | **Clamping silencioso a cero y signo ambiguo:** `ApplyStockMovementAction` aplica `max(0, $previous + $quantity)` pero guarda `quantity = abs($quantity)`. Si había 5 y se resta 10, guarda `5 -> 0` con cantidad `10`. | `app/Actions/Inventory/ApplyStockMovementAction.php` | Inconsistencia matemática en el kárdex (`5 - 10 != 0`) y ambigüedad en `ADJUSTMENT`. |
| I6 | **Error 404 en `IN` si no existe `product_stock`:** `StoreStockMovementRequest` solo valida existencia de `product_stock` para `ADJUSTMENT`, pero `ApplyStockMovementAction` ejecuta `firstOrFail()`. | `app/Http/Requests/Inventory/StoreStockMovementRequest.php`, `app/Actions/Inventory/ApplyStockMovementAction.php` | Falla inesperada al ingresar stock por primera vez mediante movimiento `IN`. |
| I7 | **Referencia polimórfica incompleta:** `stock_movements.reference_id` guarda IDs de `Sale` y de `Purchase` sin una columna `reference_type`. | `database/migrations/2026_03_31_153330_create_stock_movements_table.php`, `app/Models/Inventory/StockMovement.php` | Imposible enlazar de forma segura el movimiento con el comprobante origen. |
| I8 | **Sin Kárdex por artículo ni filtro por producto:** `products/show.tsx` muestra historial de precios, pero ni stock por sucursal ni movimientos. `stock-movements/index.tsx` no filtra por producto. | `app/Http/Controllers/Catalog/ProductController.php`, `resources/js/pages/products/show.tsx`, `app/Http/Controllers/Inventory/StockMovementController.php`, `resources/js/pages/stock-movements/index.tsx` | No se puede auditar la evolución histórica de un artículo concreto. |
| I9 | **Permisos de empleados demasiado cerrados:** `StockMovementPolicy::create` exige `isAdmin()`, impidiendo que empleados registren entradas o mermas operativas. | `app/Policies/StockMovementPolicy.php` | Fuerza a compartir cuentas admin o impide operar correctamente en depósito/sucursal. |

### 2.2 Ventas y Caja
| # | Hallazgo | Ubicación en el código | Impacto de negocio |
|---|---|---|---|
| V1 | **Edición de montos en ventas `COMPLETED`:** Se puede modificar `discount` y `tax` en una venta ya completada, recalculando `total` sin tocar pagos ni caja. | `app/Http/Requests/Sales/UpdateSaleRequest.php`, `app/Actions/Sales/UpdateSaleAction.php` | Descuadra el total de la venta contra lo efectivamente cobrado en caja. |
| V2 | **Reversión silenciosa de caja al anular/borrar venta:** Si no hay caja abierta en la sucursal, `ReverseSaleCashMovementsAction` retorna sin error. El stock vuelve, pero el egreso de dinero nunca se registra. | `app/Actions/CashRegister/ReverseSaleCashMovementsAction.php` | Fuga silenciosa de control de efectivo/reembolsos. |
| V3 | **Eliminación de ventas completadas:** Un admin puede eliminar (`DELETE`) una venta `COMPLETED`, ocultando el comprobante y rompiendo la secuencia auditable. | `app/Policies/SalePolicy.php`, `app/Actions/Sales/DeleteSaleAction.php` | Violación de auditoría comercial; una venta completada solo debe anularse (`CANCELLED`). |

### 2.3 Compras y Costos
| # | Hallazgo | Ubicación en el código | Impacto de negocio |
|---|---|---|---|
| C1 | **Actualización de costo sin auditoría:** Al recibir una compra con `update_product_cost = true`, se actualiza `product->cost` sin crear un `PriceChange`. | `app/Actions/Purchases/ReceivePurchaseAction.php` | El historial de costos del producto queda incompleto frente a los cambios hechos desde compras. |

---

## 3. Mapa de Fases y Dependencias

Cada fase está diseñada para completarse en **una sesión independiente** con sus propios tests y verificación.

| Fase | Nombre | Alcance principal | Depende de | Prioridad |
|---|---|---|---|---|
| **Fase 1** | Saneamiento del modelo `StockMovement` y motor de movimientos | Migración (`type`, `delta`, `reason_code`, `reference_type`), corrección de `ApplyStockMovementAction` y backfill | Ninguna | Crítica |
| **Fase 2** | Eliminación de sobrescritura directa de stock (Web + MCP) | `ProductStock` solo configura `min_stock`/`location`; stock inicial vía movimiento; refactor de `bulk_set_stock` | Fase 1 | Crítica |
| **Fase 3** | Salidas manuales, Transferencias entre sucursales y Permisos | Tipo `OUT` en UI, motivos tipificados, módulo `StockTransfer` atómico, matriz de permisos `employee` vs `admin` | Fase 1 y 2 | Alta |
| **Fase 4** | Kárdex por artículo y filtros avanzados de movimientos | Stock por sucursal + Kárdex en `products/show`, filtro por producto y links a documentos origen en `stock-movements/index` | Fase 1 (mejor tras Fase 3) | Alta |
| **Fase 5** | Blindaje de Ventas y Caja | Inmutabilidad de ventas `COMPLETED`, bloqueo de borrado de ventas completadas, caja abierta obligatoria al anular | Ninguna (paralelizable) | Media-Alta |
| **Fase 6** | Blindaje de Compras y Auditoría de Costos | Registro de `PriceChange` en `ReceivePurchaseAction` y pruebas de regresión | Ninguna (paralelizable) | Media |

---

## 4. Detalle Técnico por Fase

---

### Fase 1: Saneamiento del Modelo `StockMovement` y Motor de Movimientos

**Objetivo:** Establecer una base de datos y una acción central (`ApplyStockMovementAction`) matemáticamente exactas, extensibles y auditables antes de tocar la UI o agregar nuevos flujos.

#### Cambios en Base de Datos (Nueva migración)
1. En la tabla `stock_movements`:
   - Cambiar `type` de `enum(...)` a `string('type', 32)` con índice (evita migraciones frágiles al agregar tipos en SQLite/MySQL/PostgreSQL).
   - Agregar `delta` (`decimal(10, 3)`) con signo (`+` entradas/ajustes positivos, `-` salidas/ajustes negativos), manteniendo `quantity` (`decimal(10, 3)`) siempre positiva (`abs(delta)`).
   - Agregar `reason_code` (`string('reason_code', 40)->nullable()`) para clasificar motivos estructurados.
   - Agregar `reference_type` (`string('reference_type', 100)->nullable()`) junto a `reference_id`, con índice compuesto `['reference_type', 'reference_id']`.
   - Agregar índice compuesto `['product_id', 'branch_id', 'created_at']` para optimizar las consultas de Kárdex.
2. **Backfill de datos existentes** (en la misma migración o migración de datos):
   - Calcular `delta = current_stock - previous_stock` para registros existentes.
   - Poblar `reference_type` cuando `reference_id IS NOT NULL`:
     - Si `reason` empieza por `Venta ` o `Reversión venta ` -> `Sale::class`.
     - Si `reason` empieza por `Compra ` -> `Purchase::class`.

#### Cambios en Enums y Modelos
1. **`app/Enums/StockMovementType.php`**:
   - Casos: `In` (`IN`), `Out` (`OUT`), `Adjustment` (`ADJUSTMENT`), `TransferOut` (`TRANSFER_OUT`), `TransferIn` (`TRANSFER_IN`).
   - Métodos auxiliares: `label()`, `isPositive()`, `isNegative()`, `allowsManualCreation()`.
2. **Nuevo Enum `app/Enums/StockMovementReason.php`**:
   - Casos sugeridos:
     - `InitialStock` (`INITIAL_STOCK` — "Stock inicial")
     - `Purchase` (`PURCHASE` — "Recepción de compra")
     - `Sale` (`SALE` — "Venta")
     - `SaleReversal` (`SALE_REVERSAL` — "Anulación de venta")
     - `CustomerReturn` (`CUSTOMER_RETURN` — "Devolución de cliente")
     - `DamageLoss` (`DAMAGE_LOSS` — "Rotura / Defecto / Merma")
     - `Expired` (`EXPIRED` — "Vencimiento")
     - `InternalUse` (`INTERNAL_USE` — "Consumo interno")
     - `PhysicalCount` (`PHYSICAL_COUNT` — "Conteo físico / Inventario")
     - `Transfer` (`TRANSFER` — "Transferencia entre sucursales")
     - `Other` (`OTHER` — "Otro")
   - Helper `forMovementType(StockMovementType $type): array` para filtrar opciones válidas por tipo.
3. **`app/Models/Inventory/StockMovement.php`**:
   - Actualizar `#[Fillable([...])]` y `casts()` (`delta => 'decimal:3'`, `reason_code => StockMovementReason::class`).
   - Agregar relación polimórfica `reference(): MorphTo`.

#### Cambios en Acciones de Inventario
1. **`app/Actions/Inventory/ApplyStockMovementAction.php`**:
   - Aceptar opcionalmente `reason_code`, `reference_type`, `reference_id`.
   - **Auto-creación de `ProductStock` en entradas:** Si el movimiento es positivo (`IN`, `TRANSFER_IN`) y no existe fila en `product_stock` para `(product_id, branch_id)`, crearla con `stock = 0, min_stock = 0` dentro de la transacción (con `lockForUpdate()`).
   - **Cálculo de `delta` explícito:**
     - `IN` / `TRANSFER_IN`: `quantity` debe ser `> 0`, `delta = +abs(quantity)`.
     - `OUT` / `TRANSFER_OUT`: `quantity` debe ser `> 0`, `delta = -abs(quantity)`.
     - `ADJUSTMENT`: `quantity` distinta de `0` (con signo), `delta = quantity`.
   - **Eliminar el clamping silencioso `max(0, ...)`:** Si `$previous + $delta < 0`, lanzar `ValidationException` indicando el stock disponible (`"Stock insuficiente. Disponible: {$previous}"`).
   - Garantizar invariante: `$current = round($previous + $delta, 3)` y guardar `quantity = abs($delta)` y `delta = $delta`.
2. **Actualizar consumidores internos:**
   - `ProcessSaleStockOutAction.php`: guardar `delta = -$quantity`, `reason_code = StockMovementReason::Sale`, `reference_type = Sale::class`.
   - `ReverseSaleStockOutAction.php`: guardar `delta = +$quantity`, `reason_code = StockMovementReason::SaleReversal`, `reference_type = Sale::class`.
   - `ReceivePurchaseAction.php`: guardar `delta = +$quantity`, `reason_code = StockMovementReason::Purchase`, `reference_type = Purchase::class`.
   - `BulkApplyStockMovementsAction.php`: alinear la simulación (`dry_run`) y ejecución con el nuevo comportamiento sin clamping a cero (reportar error de stock insuficiente en lugar de warning de recorte a 0).
3. **`app/Data/Inventory/StockMovementData.php`**:
   - Exponer `delta`, `reason_code`, `reason_code_label`, `reference_type`, `reference_id`.

#### Criterios de Aceptación y Tests (Fase 1)
- [ ] Un movimiento `OUT` o `ADJUSTMENT` negativo que excede el stock disponible lanza `ValidationException` y no modifica `product_stock`.
- [ ] Un movimiento `IN` para un producto sin fila previa en `product_stock` crea el registro y aplica el saldo correctamente.
- [ ] Todo movimiento generado (manual, venta, reversión, compra) cumple `previous_stock + delta === current_stock` y guarda `reference_type` + `reason_code`.
- [ ] Suite de tests de inventario, ventas, compras y MCP en verde + `vendor/bin/pint --dirty --format agent`.

---

### Fase 2: Eliminación de Sobrescritura Directa de Stock (Web + MCP)

**Objetivo:** Cerrar todas las puertas traseras que permiten modificar `product_stock.stock` sin generar un `StockMovement`.

#### Cambios en Backend (Web)
1. **`app/Http/Requests/Inventory/UpdateProductStockRequest.php`** y **`app/Actions/Inventory/UpdateProductStockAction.php`**:
   - Eliminar `stock` de las reglas de validación y de los campos actualizables.
   - Solo permitir actualizar `min_stock` y `location`.
2. **`app/Http/Requests/Inventory/StoreProductStockRequest.php`** y **`app/Actions/Inventory/UpsertProductStockAction.php`**:
   - Renombrar semánticamente el flujo a "Alta de configuración de stock en sucursal" (o mantener ruta `product-stock.store` sin romper URLs):
     - Si ya existe registro `(product_id, branch_id)`, fallar validación indicando que ya está configurado en esa sucursal (o redirigir a editar `min_stock`/`location`), **nunca pisar `stock`**.
     - Si es nuevo: crear `ProductStock` con `stock = 0`, `min_stock`, `location`; si el usuario ingresó `initial_stock > 0`, invocar `ApplyStockMovementAction` dentro de la misma transacción con `type = IN`, `reason_code = StockMovementReason::InitialStock`, `reason = 'Stock inicial'`.
3. **`app/Http/Controllers/Inventory/ProductStockController.php`**:
   - Pasar `$request->user()?->id` en `store` para registrar el autor del stock inicial.

#### Cambios en Frontend (Web)
1. **`resources/js/pages/product-stock/edit.tsx`**:
   - Mostrar el stock actual en modo **solo lectura** (con nota explicativa: *"Para modificar la cantidad, registrá un movimiento de stock"* + botón/link directo a `stock-movements.create` con `product_id` y `branch_id` preseleccionados).
   - Dejar editables únicamente `min_stock` y `location`.
2. **`resources/js/pages/product-stock/create.tsx`**:
   - Etiquetar claramente el campo como *"Stock inicial"* (aclarando que generará un movimiento de entrada inicial si es mayor a 0).
3. **`resources/js/pages/product-stock/index.tsx`**:
   - Revisar etiquetas de acciones: cambiar "Editar" por "Configurar" (o ícono claro) y añadir acción rápida "Registrar movimiento" por fila.

#### Cambios en MCP (`BulkSetStockTool` / `BulkUpsertProductStockAction`)
1. **`app/Actions/Inventory/BulkUpsertProductStockAction.php`** y **`app/Mcp/Tools/BulkSetStockTool.php`**:
   - Nunca sobrescribir `stock` silenciosamente.
   - Exigir `reason` (o `default_reason`, por ejemplo `"Conteo físico inicial"` / `"Relevamiento de inventario"`) cuando alguna fila modifica o inicializa `stock`, y recibir `userId`.
   - Comportamiento por fila dentro de la transacción:
     - Si `ProductStock` no existe: crear con `stock = 0`, `min_stock`, `location`; si `target > 0`, aplicar `ApplyStockMovementAction` (`IN`, `reason_code = InitialStock`).
     - Si `ProductStock` ya existe: actualizar `min_stock`/`location` si cambiaron; si `target !== existing->stock`, calcular `delta = target - existing->stock` y aplicar `ApplyStockMovementAction` (`ADJUSTMENT`, `quantity = delta`, `reason_code = PhysicalCount`).
   - En `dry_run: true`, previsualizar explícitamente qué movimiento de stock se generaría (`delta`, `type`, `previous_stock -> current_stock`).

#### Criterios de Aceptación y Tests (Fase 2)
- [ ] Enviar `stock` en `PUT /product-stock/{id}` no altera la columna `stock` (solo actualiza `min_stock` y `location`).
- [ ] Crear un `ProductStock` nuevo con stock inicial `10` crea el registro con `stock = 10` **y** un `StockMovement` (`IN`, `INITIAL_STOCK`, `0 -> 10`).
- [ ] Intentar crear un `ProductStock` duplicado vía `POST /product-stock` no pisa el stock existente.
- [ ] `BulkSetStockTool` (MCP) genera movimientos de stock auditados para cada diferencia o alta inicial, y su `dry_run` reporta los deltas.
- [ ] Actualizar tests existentes de `ProductStockTest` y `BulkSetStockToolTest` + `pnpm run build` y `vendor/bin/pint --dirty --format agent`.

---

### Fase 3: Salidas Manuales, Transferencias entre Sucursales y Permisos

**Objetivo:** Cubrir todos los escenarios reales de depósito/sucursal: entradas, salidas por merma/desecho, ajustes de conteo físico y transferencias entre sucursales, con permisos acordes a roles.

#### 3.1 Salidas Manuales (`OUT`) y Motivos Tipificados
1. **`app/Http/Controllers/Inventory/StockMovementController.php`**:
   - En `create()`, enviar los tipos manuales permitidos según rol del usuario (`IN`, `OUT`, y `ADJUSTMENT` si es admin) y el catálogo de `StockMovementReason` agrupado o etiquetado por tipo.
   - Aceptar query params opcionales `product_id` y `branch_id` para preseleccionar el formulario cuando se navega desde Inventario o Ficha de Producto.
2. **`app/Http/Requests/Inventory/StoreStockMovementRequest.php`**:
   - Permitir `type` en `IN`, `OUT`, `ADJUSTMENT` (validando permiso por tipo: `ADJUSTMENT` solo para `admin`).
   - Para `OUT`: exigir `quantity > 0` y validar que exista stock suficiente en la sucursal.
   - Validar `reason_code` (requerido, válido para el `type` elegido) y `reason` (detalle/observaciones; obligatorio si `reason_code === OTHER`, opcional o requerido con máximo 255 caracteres).
3. **`resources/js/pages/stock-movements/create.tsx`**:
   - Mostrar los 3 tipos (`Entrada`, `Salida`, `Ajuste` según permiso).
   - Selector de `Motivo` (`reason_code`) dinámico según el tipo elegido (ej. en `Salida`: Rotura/Defecto, Vencimiento, Consumo interno, Otro).
   - Campo de `Observaciones / Detalle` (`reason`).
   - Mostrar el stock actual disponible del producto seleccionado en la sucursal (opcional vía búsqueda o prop) para mejor UX.

#### 3.2 Transferencias entre Sucursales (`StockTransfer`)
1. **Base de datos (Nueva migración):**
   - Tabla `stock_transfers`:
     - `id`, `transfer_number` (string único, ej. `TRF-00001`), `from_branch_id` (FK `branches`), `to_branch_id` (FK `branches`), `user_id` (FK `users`), `notes` (text nullable), `created_at`, `updated_at`.
   - Tabla `stock_transfer_items`:
     - `id`, `stock_transfer_id` (FK cascade), `product_id` (FK restrict), `quantity` (`decimal(10, 3)`).
   *(Nota: se inicia con transferencia inmediata atómica; en el futuro puede extenderse con columna `status`: `IN_TRANSIT` / `RECEIVED` si el negocio maneja tiempos de traslado entre depósitos distantes).*
2. **Modelos y Acciones:**
   - Modelos `App\Models\Inventory\StockTransfer` y `App\Models\Inventory\StockTransferItem` + factories.
   - `App\Actions\Inventory\GenerateTransferNumberAction` (o secuencia atómica similar a ventas/compras).
   - `App\Actions\Inventory\CreateStockTransferAction`:
     - Dentro de `DB::transaction`:
       - Validar `from_branch_id !== to_branch_id`.
       - Bloquear filas de `product_stock` de origen en orden determinístico por `product_id` (`lockForUpdate()`).
       - Validar stock suficiente para todos los ítems (acumulando cantidades si un producto se repite o prohibiendo duplicados).
       - Crear `StockTransfer` y sus `items`.
       - Para cada ítem:
         - Ejecutar `ApplyStockMovementAction` en origen: `type = TRANSFER_OUT`, `quantity = $item->quantity`, `reason_code = Transfer`, `reason = "Transferencia {$transfer->transfer_number} hacia {$toBranch->name}"`, `reference_type = StockTransfer::class`, `reference_id = $transfer->id`.
         - Ejecutar `ApplyStockMovementAction` en destino: `type = TRANSFER_IN`, `quantity = $item->quantity`, `reason_code = Transfer`, `reason = "Transferencia {$transfer->transfer_number} desde {$fromBranch->name}"`, `reference_type = StockTransfer::class`, `reference_id = $transfer->id`.
3. **Rutas, Controlador, Policy y UI:**
   - `StockTransferController` (`index`, `create`, `store`, `show`) + `StoreStockTransferRequest` + `StockTransferPolicy`.
   - Rutas en `routes/web.php`: `stock-transfers` (`index`, `create`, `store`, `show`).
   - Páginas React: `resources/js/pages/stock-transfers/index.tsx`, `create.tsx`, `show.tsx`, y acceso en la navegación lateral bajo Inventario.

#### 3.3 Matriz de Permisos de Inventario
Revisar `StockMovementPolicy` y `StockTransferPolicy` (y compartir capabilities en `HandleInertiaRequests`):
| Acción | `employee` | `admin` |
|---|---|---|
| Ver stock y movimientos / kárdex | Sí | Sí |
| Configurar `min_stock` y `location` | No | Sí |
| Registrar `IN` (entrada) y `OUT` (merma/salida) | Sí | Sí |
| Registrar transferencia entre sucursales | Sí | Sí |
| Registrar `ADJUSTMENT` (ajuste de conteo físico) | No | Sí |

*(Si en el negocio preferís que `IN` manual sea solo de `admin` y que empleados solo reciban vía compras o solo registren `OUT`/transferencias, ajustar esta tabla en `StockMovementPolicy` antes de implementar).*

#### Criterios de Aceptación y Tests (Fase 3)
- [ ] Registrar una salida `OUT` descuenta stock, valida stock suficiente y guarda `delta` negativo + `reason_code`.
- [ ] Una transferencia entre Sucursal A y Sucursal B descuenta en A y suma en B atómicamente, creando ambos movimientos (`TRANSFER_OUT` y `TRANSFER_IN`) vinculados a `StockTransfer`.
- [ ] Si falla cualquier ítem de la transferencia por stock insuficiente, hace rollback completo sin alterar ninguna sucursal.
- [ ] No permite transferir de una sucursal a sí misma.
- [ ] Un empleado puede registrar los movimientos habilitados, pero recibe `403` si intenta enviar `type = ADJUSTMENT`.

---

### Fase 4: Kárdex por Artículo y Mejoras en Movimientos

**Objetivo:** Dar visibilidad completa de la historia de stock de cada producto, equivalente en calidad al historial de precios que ya existe en el sistema.

#### 4.1 Kárdex en la Ficha del Producto (`products/show`)
1. **`app/Http/Controllers/Catalog/ProductController.php` (`show`)**:
   - Cargar stocks actuales del producto por sucursal (`productStocks` con `branch:id,name`, `stock`, `min_stock`, `location`, indicador `is_low_stock`).
   - Cargar movimientos de stock del producto (`kardex`) paginados (ej. 20 por página, query param separado `kardex_page` o reload parcial de Inertia) con filtros:
     - `branch_id` (opcional)
     - `type` (opcional)
     - `date_from`, `date_to` (opcionales)
   - Calcular resumen del período filtrado: `total_in` (suma de `delta > 0`), `total_out` (suma de `abs(delta < 0)`), `net_change` (`total_in - total_out`).
   - Resolver el enlace/etiqueta del documento origen (`reference_type` + `reference_id`) sin N+1 (precargando `Sale`, `Purchase` y `StockTransfer` referenciados o vía relación `morphTo`).
2. **`resources/js/pages/products/show.tsx`**:
   - Sección **"Stock por sucursal"**: tabla con sucursal, ubicación, stock actual, stock mínimo, badge de stock bajo y botón rápido *"Nuevo movimiento"* (prellenando `product_id` y `branch_id`).
   - Sección **"Kárdex de stock"**:
     - Barra de filtros (sucursal, tipo, desde, hasta).
     - Tarjetas/resumen de totales del período (Entradas, Salidas, Neto).
     - Tabla cronológica (más reciente primero): Fecha/hora, Sucursal, Tipo (badge), Motivo, Documento origen (link clickeable a Venta / Compra / Transferencia), Variación (`+10` en verde / `-2` en rojo), Stock anterior, Stock resultante, Usuario.
     - Paginación preservando estado/scroll.

#### 4.2 Mejoras en el Listado Global (`stock-movements/index`)
1. **`app/Http/Controllers/Inventory/StockMovementController.php` (`index`)**:
   - Agregar filtro por producto (`search` por nombre/SKU/código de barras o `product_id`) y por usuario (`user_id`).
   - Exponer referencia clickeable al comprobante origen.
2. **`resources/js/pages/stock-movements/index.tsx`**:
   - Agregar input de búsqueda por producto (nombre/SKU) y selector de usuario.
   - Mostrar variación con signo (`delta`) y link clickeable al documento origen + link al producto (`products.show`) desde el nombre del artículo.

#### Criterios de Aceptación y Tests (Fase 4)
- [ ] `GET /products/{product}` devuelve el stock por sucursal y el kárdex paginado con filtros funcionando correctamente (`branch_id`, `type`, `date_from`, `date_to`).
- [ ] El resumen del período del kárdex coincide con la suma de los movimientos filtrados.
- [ ] `GET /stock-movements` filtra correctamente por producto (nombre/SKU o `product_id`) y enlaza al documento origen sin N+1.
- [ ] Compilación frontend (`pnpm run build`) sin errores de TypeScript.

---

### Fase 5: Blindaje del Proceso de Ventas y Caja

**Objetivo:** Eliminar inconsistencias contables entre ventas, stock y caja.

#### Cambios en Backend
1. **Inmutabilidad de ventas `COMPLETED`:**
   - En `app/Http/Requests/Sales/UpdateSaleRequest.php`:
     - Si `$sale->status === SaleStatus::Completed`:
       - Prohibir cambios en `discount`, `tax` y `payments` (rechazar con error de validación si difieren de los actuales o ignorar/validar estrictamente).
       - Solo permitir modificar `notes` o cambiar `status` a `CANCELLED`.
     - Si `$sale->status === SaleStatus::Cancelled`:
       - Solo permitir editar `notes` (no `discount`, `tax`, `payments`, ni `status`).
   - En `app/Actions/Sales/UpdateSaleAction.php`:
     - Recalcular `discount`, `tax` y `total` únicamente cuando `$previousStatus === SaleStatus::Pending`.
     - Usar `lockForUpdate()` sobre la venta al inicio de la transacción para evitar doble anulación o doble completado por concurrencia.
2. **Prohibir eliminación de ventas completadas:**
   - En `app/Policies/SalePolicy.php`:
     - `delete(User $user, Sale $sale)`: retornar `$sale->status === SaleStatus::Pending` (o para admin también `Pending`, nunca `Completed`).
   - En `app/Actions/Sales/DeleteSaleAction.php`:
     - Bloquear con `ValidationException` si `$sale->status !== SaleStatus::Pending` (`"No se puede eliminar una venta completada o anulada. Utilizá la anulación."`).
3. **Caja abierta obligatoria al anular una venta con pagos:**
   - En `app/Actions/CashRegister/ReverseSaleCashMovementsAction.php`:
     - Si `$sale->payments` no está vacío y no existe una caja abierta para `$sale->branch_id`, lanzar `ValidationException` (`"No hay una caja abierta para esta sucursal. Abrí una caja para registrar la devolución de la venta."`) en lugar de retornar silenciosamente.
   - También validar esta condición en `UpdateSaleRequest` cuando se pasa de `COMPLETED` a `CANCELLED` para devolver el error limpiamente en el formulario.

#### Cambios en Frontend
1. **`resources/js/pages/sales/edit.tsx`**:
   - Si `sale.status === 'COMPLETED'`, deshabilitar/ocultar los campos de `discount` y `tax`, mostrando claramente que solo se pueden editar observaciones o anular la venta.
2. **`resources/js/pages/sales/show.tsx`** y **`resources/js/pages/sales/index.tsx`**:
   - Ocultar el botón de eliminar para ventas `COMPLETED` (dejarlo solo para `PENDING`), promoviendo el flujo de anulación.

#### Criterios de Aceptación y Tests (Fase 5)
- [ ] Intentar modificar `discount` o `tax` en una venta `COMPLETED` falla con error de validación y el `total` permanece intacto.
- [ ] Intentar eliminar (`DELETE`) una venta `COMPLETED` (incluso siendo admin) es rechazado (`403` / `ValidationException`).
- [ ] Anular una venta `COMPLETED` sin caja abierta falla con error de validación y hace rollback (ni el estado ni el stock cambian).
- [ ] Anular una venta `COMPLETED` con caja abierta revierte stock (`IN`, `SALE_REVERSAL`), registra `CashMovement` (`SaleRefund`) y cambia estado a `CANCELLED`.

---

### Fase 6: Blindaje del Proceso de Compras y Auditoría de Costos

**Objetivo:** Garantizar que el historial de precios/costos refleje también las actualizaciones originadas al recibir compras de proveedores.

#### Cambios en Backend
1. **`app/Actions/Purchases/ReceivePurchaseAction.php`**:
   - Cuando `$updateProductCost` es `true` y `$item->product !== null`:
     - Comparar costo anterior (`$previousCost`) con el nuevo (`$item->unit_cost`, formateado a 2 decimales como en `UpdateProductAction`).
     - Si cambió, actualizar `$item->product->update(['cost' => $item->unit_cost])` **y** crear un `PriceChange`:
       - `product_id`: `$item->product->id`
       - `user_id`: `$userId ?? Auth::id()`
       - `previous_price` / `new_price`: `$item->product->price` (sin cambio de precio de venta)
       - `previous_cost`: `$previousCost`
       - `new_cost`: `$newCost`
       - `percentage`: `null` (o variación porcentual de costo si aplica)
       - `reason`: `"Recepción compra {$lockedPurchase->purchase_number}"`
       - `batch_id`: `null`

#### Criterios de Aceptación y Tests (Fase 6)
- [ ] Recibir una compra con `update_product_cost = true` cuando el costo varía crea un registro en `price_changes` con `previous_cost`, `new_cost`, usuario y motivo con el número de compra.
- [ ] Si `update_product_cost = true` pero el costo es idéntico al actual, no crea registros redundantes en `price_changes`.
- [ ] Si `update_product_cost = false`, no modifica `product->cost` ni crea `PriceChange`.

---

## 5. Backlog Futuro (Fuera del Alcance Inicial)

Ideas detectadas durante el análisis que conviene mantener registradas para iteraciones posteriores una vez cerradas las 6 fases anteriores:

- **Transferencias en 2 pasos (`IN_TRANSIT` -> `RECEIVED`):** útil si las sucursales están físicamente separadas y la mercadería tarda horas o días en llegar (con cuenta de "stock en tránsito").
- **Recepciones parciales de compras:** permitir recibir 60 de 100 unidades pedidas dejando la compra en estado `PARTIALLY_RECEIVED`.
- **Devolución a proveedor / anulación de compra recibida:** flujo controlado para revertir mercadería ingresada por error o devuelta al proveedor (generando `OUT` referenciado a la compra).
- **Integración financiera de compras:** vincular pagos a proveedores con egresos de caja o módulo de cuentas corrientes / cuentas por pagar.
- **Motivo obligatorio de anulación de ventas:** columna dedicada `cancelled_at`, `cancelled_by_user_id`, `cancellation_reason` en `sales`.
- **Exportación de Kárdex:** exportar el kárdex de un artículo a CSV/PDF para auditorías contables.

---

## 6. Guía Operativa para Agentes en Futuras Sesiones

Al iniciar una nueva sesión para implementar una fase de este plan:

1. **Leer el contexto mínimo:**
   - Leer este documento (`docs/business-processes-refactor-plan.md`), enfocándose en la fase asignada y verificando que las fases de las que depende ya estén implementadas.
   - Revisar `AGENTS.md` y activar las skills relevantes (`laravel-best-practices`, `inertia-react-development`, `wayfinder-development`, `testing-best-practices`, `mcp-development` según corresponda).
2. **No mezclar fases:** implementar una fase completa por sesión/PR para mantener cambios revisables y acotados.
3. **Verificación obligatoria antes de cerrar cada fase:**
   - Ejecutar los tests afectados: `php artisan test --compact <ruta-o-filtro>`
   - Ejecutar la suite completa si la fase toca modelos centrales (`StockMovement`, `ProductStock`, `Sale`, `Purchase`): `php artisan test --compact`
   - Formatear PHP modificado: `vendor/bin/pint --dirty --format agent`
   - Si hubo cambios en rutas/controladores o frontend: regenerar Wayfinder/tipos si aplica y correr `pnpm run build` (y `pnpm run types` si existe en `package.json`).
4. **Actualizar estado:** Al terminar cada fase, marcar sus checkboxes en la sección correspondiente de este documento o agregar una nota breve con la fecha y decisiones tomadas.
