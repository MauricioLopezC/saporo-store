# MVP Roadmap — Saporo Store (Ferretería)

Plan de implementación para llevar **Saporo Store** de proyecto de portafolio a un **MVP operativo para una ferretería real** (multi-sucursal).

Este documento sirve como referencia viva entre sesiones para mantener continuidad de alcance, prioridades y decisiones de negocio. Para el listado general más amplio de ideas, ver también [`BACKLOG.md`](./BACKLOG.md).

---

## Decisiones de negocio y flujo de trabajo acordadas

- **Flujo de Git**: trabajar cada bloque en una rama feature dedicada (ej. `feat/payments-and-cash-register`), dividida en entregas incrementales probadas (`php artisan test --compact`, `vendor/bin/pint --dirty --format agent`, `pnpm run types:check`, `pnpm run build`), y mergear a `master` al cerrar cada bloque. Usar `git worktree` solo si se decide paralelizar dos dominios independientes que no compartan archivos centrales.
- **Regla de caja abierta**: es **obligatorio** que exista una caja abierta en la sucursal para registrar o completar una venta (`SaleStatus::Completed`).
- **Alcance de la caja**: **1 caja abierta por sucursal**; varios empleados pueden registrar ventas y movimientos sobre la misma caja abierta de su sucursal.
- **Integridad de estados en ventas**: corregir `UpdateSaleAction` para que al pasar una venta de `COMPLETED → CANCELLED` se revierta el stock automáticamente (igual que al eliminarla) y bloquear transiciones inválidas.
- **Permisos incrementales**: cada módulo nuevo nace con sus Policies/reglas de rol (`Admin` vs `Employee`), y el Bloque #5 realiza el barrido completo sobre todos los módulos existentes.

---

## Estado general del MVP (v1.0)

- [ ] **Bloque #1 — Medios de pago y Caja diaria** *(en progreso)*
  - [x] Parte 1A: Medios de pago en ventas (simples y mixtos) + fix reversa de stock al cancelar
  - [ ] Parte 1B: Caja diaria (apertura, movimientos automáticos/manuales y cierre con arqueo)
- [ ] **Bloque #2 — Operación rápida de mostrador (POS)**
- [ ] **Bloque #3 — Compras a proveedores (`Purchases`)**
- [ ] **Bloque #4 — Actualización masiva de precios e historial**
- [ ] **Bloque #5 — Permisos reales por rol (`Admin` vs `Employee`)**

---

## Bloque #1 — Medios de pago y Caja diaria

**Rama sugerida:** `feat/payments-and-cash-register`

### Parte 1A — Medios de pago en ventas (simples y mixtos)

- [x] **Enum `App\Enums\PaymentMethod`**: `Cash` (Efectivo), `DebitCard` (Débito), `CreditCard` (Crédito), `BankTransfer` (Transferencia), `Other` (Otro).
- [x] **Migración y modelo `sale_payments` (`App\Models\Sales\SalePayment`)**:
  - `id`, `sale_id` (FK a `sales`), `payment_method` (string/enum), `amount` (`decimal(10,2)`), `amount_tendered` (`decimal(10,2)`, nullable — para efectivo y cálculo de vuelto), `reference` (`string`, nullable — cupón/comprobante), `created_at` / `updated_at`.
  - Relación `payments(): HasMany` en `Sale`.
- [x] **DTOs**: `App\Data\Sales\SalePaymentData` e incorporación en `SaleData`.
- [x] **Actions y validación**:
  - `StoreSaleRequest` y `CreateSaleAction`: aceptar `payments[]`. Cuando `status === COMPLETED`, validar que exista al menos un pago y que la suma de `payments[].amount` coincida con el `total` de la venta. Para `PENDING`, los pagos son opcionales.
  - `UpdateSaleAction`: permitir registrar `payments[]` al pasar `PENDING → COMPLETED`.
  - **Fix de stock**: si una venta pasa de `COMPLETED → CANCELLED`, ejecutar `ReverseSaleStockOutAction` dentro de la misma transacción. Evitar transiciones inconsistentes (ej. recompletar una venta cancelada sin control).
- [x] **UI**:
  - `resources/js/pages/sales/create.tsx`: sección de pagos prellenada con 1 línea en Efectivo por el total, campo opcional "Con cuánto paga" con cálculo automático de vuelto, y botón `+ Agregar otro medio de pago` para pagos combinados.
  - `resources/js/pages/sales/show.tsx` y `sales/index.tsx`: mostrar los medios de pago registrados (y vuelto si aplica).
- [x] **Tests (Pest)**:
  - Venta simple en efectivo/tarjeta, pago mixto, rechazo cuando la suma de pagos ≠ total, `PENDING → COMPLETED` con pago, `COMPLETED → CANCELLED` revirtiendo stock y generando movimiento de reversa.

### Parte 1B — Caja diaria (apertura, movimientos y cierre con arqueo)

Nuevo dominio `CashRegister` (`app/Models/CashRegister`, `app/Actions/CashRegister`, `app/Http/Controllers/CashRegister`, `app/Data/CashRegister`, `app/Http/Requests/CashRegister`).

- [ ] **Enums**:
  - `App\Enums\CashRegisterStatus`: `Open`, `Closed`.
  - `App\Enums\CashMovementType`: `Sale` (cobro de venta), `SaleRefund` (anulación/devolución), `Income` (ingreso manual), `Expense` (gasto menor), `Withdrawal` (retiro).
- [ ] **Migraciones y modelos**:
  - `cash_registers`: `id`, `branch_id` (FK), `opened_by_user_id` (FK `users`), `closed_by_user_id` (nullable FK `users`), `status`, `opening_amount` (`decimal(10,2)`), `expected_closing_amount` (`decimal(10,2)`, nullable), `actual_closing_amount` (`decimal(10,2)`, nullable), `difference` (`decimal(10,2)`, nullable), `opened_at`, `closed_at` (nullable), `notes` (nullable), timestamps.
  - `cash_movements`: `id`, `cash_register_id` (FK), `user_id` (FK), `type`, `payment_method`, `amount` (`decimal(10,2)`), `sale_id` (nullable FK `sales`), `description` (`string`), `created_at` / `updated_at`.
  - Regla de unicidad: **máximo 1 caja abierta por sucursal** (validado en `OpenCashRegisterAction` con lock/transacción).
- [ ] **Actions**:
  - `OpenCashRegisterAction`: abre caja en una sucursal con `opening_amount` (falla si ya hay una abierta en esa sucursal).
  - `RecordCashMovementAction`: registra ingresos, egresos o retiros manuales sobre la caja abierta.
  - `RecordSaleCashMovementsAction` / `ReverseSaleCashMovementsAction`: integra cobros y anulaciones/eliminaciones de ventas con la caja abierta de la sucursal.
  - `CloseCashRegisterAction`: calcula `expected_closing_amount` en efectivo (`opening_amount + efectivo ventas + ingresos - egresos - retiros - devoluciones efectivo`), calcula `difference = actual_closing_amount - expected_closing_amount` y cierra la sesión.
- [ ] **Integración obligatoria con Ventas**:
  - `CreateSaleAction` y `UpdateSaleAction` (al pasar a `COMPLETED`) exigen caja abierta en `branch_id`; si no existe, rechazan con error de validación claro indicando que debe abrirse la caja de esa sucursal.
  - Al anular (`COMPLETED → CANCELLED`) o eliminar una venta completada, registrar el movimiento `SaleRefund` en la caja abierta correspondiente.
- [ ] **UI (`resources/js/pages/cash-registers/`)**:
  - Vista de **Caja actual**: selector de sucursal, estado (abierta/cerrada), CTA "Abrir caja", resumen en vivo (efectivo esperado en cajón + totales por cada medio de pago), tabla de movimientos, acción rápida para ingreso/egreso/retiro manual y modal/pantalla de **Cierre con arqueo**.
  - Vista de **Historial de cajas cerradas** con detalle de arqueo y diferencias.
  - Enlace en el sidebar y aviso claro en `sales/create.tsx` si la sucursal seleccionada no tiene caja abierta.
- [ ] **Tests (Pest)**:
  - Apertura de caja, bloqueo de doble caja abierta en la misma sucursal, bloqueo de venta `COMPLETED` sin caja abierta, impacto automático de ventas simples y mixtas, movimientos manuales, reversa al anular/eliminar venta, y cálculo exacto de arqueo y diferencia al cerrar.

---

## Bloque #2 — Operación rápida de mostrador (POS)

**Rama sugerida:** `feat/pos-counter-workflow`

- [ ] **Sucursal por defecto por usuario**: agregar `default_branch_id` (nullable FK a `branches`) en `users`, editable en gestión de usuarios, y preseleccionarla automáticamente en ventas, caja, stock y movimientos.
- [ ] **Stock visible en tiempo real al vender**: incluir el stock disponible de la sucursal seleccionada en `products.search` y mostrarlo en `sales/create.tsx`, advirtiendo/bloqueando si la cantidad supera el stock disponible.
- [ ] **Ubicación física en depósito/góndola**: agregar campo `location` (nullable `string(100)`, ej. `Pasillo 2 - Estante B`) en `product_stock` y mostrarlo en stock y búsqueda de mostrador.
- [ ] **Escaneo rápido con lector de código de barras**: input principal en `sales/create.tsx` que al recibir código + `Enter` busca coincidencia exacta por `barcode` (o `sku`), suma `+1` si ya está en el carrito o agrega una nueva línea automáticamente.
- [ ] **Impresión de comprobante / ticket**: botón de impresión en `sales/show.tsx` con vista limpia (`@media print` para ticket térmico 80mm y formato A4) con datos de sucursal, número de venta, ítems, totales, medios de pago y vuelto.

---

## Bloque #3 — Compras a proveedores (`Purchases`)

**Rama sugerida:** `feat/supplier-purchases`

- [ ] **Nuevo dominio `Purchases`**: tablas `purchases` (`purchase_number`, `branch_id`, `supplier_id`, `user_id`, `status`, `invoice_number`, `total`, `notes`, `received_at`) y `purchase_items` (`purchase_id`, `product_id`, `quantity`, `unit_cost`, `subtotal`).
- [ ] **Estados (`PurchaseStatus`)**: `Draft`, `Ordered`, `Received`, `Cancelled`.
- [ ] **Recepción de mercadería (`ReceivePurchaseAction`)**: al marcar como `Received`, generar movimientos `StockMovementType::In` en `stock_movements`, actualizar `product_stock` con `lockForUpdate()`, y ofrecer opción para actualizar `products.cost` con el nuevo costo unitario.
- [ ] **Reposición rápida desde alertas de stock bajo**: acción desde Dashboard / `product-stock` para prellenar un borrador de compra agrupado por proveedor.
- [ ] **UI y Tests**: CRUD completo, recepción de mercadería y validación de impacto en stock y ledger.

---

## Bloque #4 — Actualización masiva de precios e historial

**Rama sugerida:** `feat/bulk-price-updates`

- [ ] **Historial de precios**: tabla `price_changes` (o `product_price_histories`) registrando `product_id`, `user_id`, `previous_price`, `new_price`, `previous_cost`, `new_cost`, `percentage`, `reason`, `batch_id`, `created_at`.
- [ ] **Actualización masiva**: filtrar productos por proveedor, categoría o selección manual; aplicar aumento/descuento porcentual sobre `price` y/o `cost` con opción de redondeo (ej. a múltiplos de 10 o 100).
- [ ] **Vista previa antes de confirmar**: mostrar tabla con precio actual, precio nuevo y diferencia antes de ejecutar la actualización atómica.
- [ ] **UI y Tests**: pantalla dedicada en Catálogo + historial consultable en `products/show.tsx`.

---

## Bloque #5 — Permisos reales por rol (`Admin` vs `Employee`)

**Rama sugerida:** `feat/role-permissions`

- [ ] **Policies completas por dominio** (extendiendo el patrón de `UserPolicy`):
  - `SalePolicy`: solo `Admin` puede anular/eliminar ventas completadas o editar ventas cerradas.
  - `ProductPolicy` / `ProductData`: ocultar `cost` y márgenes a `Employee`; restringir creación/eliminación/actualización masiva de precios a `Admin`.
  - `StockMovementPolicy` / `ProductStockPolicy`: restringir ajustes manuales de stock y configuración de mínimos a `Admin` (o permisos específicos).
  - `BranchPolicy`, `SupplierPolicy`, `CategoryPolicy`, `PurchasePolicy`, `CashRegisterPolicy`: restringir administración estructural y cierre/auditoría sensible según rol.
- [ ] **UI coherente con permisos**: exponer permisos/capacidades del usuario autenticado vía `HandleInertiaRequests` para ocultar botones, columnas de costo y secciones de navegación no autorizadas (siempre respaldado por autorización en backend).
- [ ] **Tests de autorización (Pest)**: verificar `403 Forbidden` para `Employee` en cada endpoint restringido y acceso correcto para `Admin`.

---

## Backlog post-MVP (v1.1 — según feedback del cliente)

- Cuenta corriente de clientes (saldo deudor, pagos parciales/totales e impacto en caja).
- Presupuestos / cotizaciones con validez, botón "Copiar para WhatsApp" y conversión a venta en 1 clic.
- Devoluciones parciales y cambios de mercadería.
- Etiquetas imprimibles de precios y códigos de barras internos (para bulonería/productos sin EAN).
- Listas de precios diferenciadas (Mostrador vs. Gremio/Contratista).
- Compra por bulto / venta fraccionada (unidad de compra + factor de conversión).
- Transferencias de stock entre sucursales (`TransferStockAction`).
- Costo histórico (`unit_cost` en `sale_items`), métricas de rentabilidad y filtros en Dashboard por sucursal/fechas.
- Importación/exportación CSV/Excel (listas de proveedores y reportes).
- Datos fiscales básicos (CUIT/RUT/DNI y condición fiscal) en clientes y sucursales pensando en facturación electrónica.
