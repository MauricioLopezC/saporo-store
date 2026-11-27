# Backlog — Saporo Store

Hoja de ruta de funcionalidades y mejoras técnicas planificadas para hacer de **Saporo Store** una herramienta completa para la operación diaria de una ferretería / comercio multi-sucursal.

> **Convenciones de prioridad**
> - **Alta (P1):** impacto directo en la operación diaria del local o integridad de datos.
> - **Media (P2):** ahorro importante de tiempo administrativo y control financiero.
> - **Baja (P3):** escalabilidad, reportes avanzados y mejoras de comodidad.

---

## 0. Deuda técnica y mejoras base

Correcciones y ajustes sobre el código existente antes o en paralelo con nuevas features.

- [x] **Corregir inconsistencia entre `product_stock` y `stock_movements`** *(P1)*
  - En `app/Actions/Inventory/ProcessSaleStockOutAction.php`, cuando `stock < quantity`, el ledger registra `current_stock = max(0, ...)` pero `$stock->decrement(...)` deja el stock negativo.
  - Definir política clara (impedir venta sin stock o permitir stock negativo de forma explícita y consistente con el ledger) y usar `lockForUpdate()` dentro de la transacción.
- [x] **Generación segura de `sale_number` en concurrencia + prefijo por sucursal** *(P1)*
  - Reemplazar `Sale::withTrashed()->count() + 1` en `app/Actions/Sales/CreateSaleAction.php` por una secuencia segura ante concurrencia y con prefijo configurable por sucursal (ej. `SUC1-000001`), según lo previsto en `SCHEMA.md`.
- [x] **Búsqueda asíncrona en servidor para productos y clientes en ventas** *(P2)*
  - En `app/Http/Controllers/Sales/SaleController.php` (`create`), evitar enviar el catálogo completo y todos los clientes en el render inicial; migrar `ProductSearchSelect` a búsqueda remota (p. ej. `useHttp` de Inertia v3) para soportar miles de SKUs.
- [x] **Mejorar búsqueda y filtros en catálogo de productos** *(P2)*
  - En `app/Http/Controllers/Catalog/ProductController.php`, incluir búsqueda por `sku` (además de `name` y `barcode`) y agregar filtros por categoría, proveedor y estado (`is_active`).

---

## 1. Operación de mostrador (POS) y comprobantes

- [ ] **Stock visible y validación en tiempo real al vender** *(P1)*
  - Mostrar en `resources/js/pages/sales/create.tsx` el stock disponible de cada producto en la sucursal seleccionada.
  - Advertir o bloquear la venta cuando la cantidad solicitada supere el stock disponible.
- [ ] **Escaneo rápido con lector de código de barras** *(P1)*
  - Incorporar un input principal de escaneo en la pantalla de venta: al escanear un código de barras + `Enter`, si el producto ya está en el carrito incrementa la cantidad en `+1`; si no está, agrega una nueva línea automáticamente.
- [ ] **Sucursal por defecto por usuario** *(P1)*
  - Agregar `default_branch_id` (nullable FK a `branches`) en `users` para preseleccionar automáticamente la sucursal en ventas, stock y movimientos.
- [ ] **Impresión de comprobante / ticket** *(P1)*
  - Agregar botón de impresión desde `resources/js/pages/sales/show.tsx` con formato limpio (`@media print` para ticket térmico 80mm y/o PDF A4) con datos de la sucursal, ítems, totales y medio de pago.
- [ ] **Presupuestos / cotizaciones** *(P2)*
  - Permitir crear presupuestos con fecha de validez que **no descuenten stock**, imprimirlos/compartirlos y convertirlos a venta en un clic (revalidando precios y stock actual).

---

## 2. Medios de pago, caja diaria y cuenta corriente

- [ ] **Medios de pago en ventas (simples y mixtos)** *(P1)*
  - Registrar cómo paga el cliente (efectivo, débito, crédito, transferencia, cuenta corriente) con soporte para pagos combinados (`sale_payments`) y cálculo automático de vuelto para efectivo.
- [ ] **Apertura, movimientos y cierre de caja (arqueo diario)** *(P1)*
  - Nuevo dominio `CashRegister` (`cash_registers`, `cash_movements`): apertura con monto inicial por sucursal/usuario, registro automático de cobros de ventas, ingresos/egresos manuales (gastos menores, retiros) y arqueo de cierre con cálculo de diferencia.
- [ ] **Cuenta corriente de clientes** *(P2)*
  - Permitir vender a cuenta corriente a clientes registrados (`customer_account_movements` o ledger de saldo).
  - Mostrar saldo deudor y movimientos en `resources/js/pages/customers/show.tsx` y permitir registrar pagos parciales o totales (impactando en caja si corresponde).

---

## 3. Compras a proveedores y transferencias de stock

- [ ] **Módulo de compras a proveedores (`Purchases`)** *(P1)*
  - Tablas `purchases` y `purchase_items` (estados: `DRAFT`, `ORDERED`, `RECEIVED`, `CANCELLED`).
  - Al marcar una compra como recibida, generar automáticamente los movimientos `StockMovementType::In` en `stock_movements`, actualizar `product_stock` y opcionalmente actualizar `products.cost`.
- [ ] **Reposición rápida desde alertas de stock bajo** *(P2)*
  - Desde las alertas de stock bajo del Dashboard o `product-stock`, permitir agrupar productos faltantes por proveedor y prellenar una orden de compra.
- [ ] **Transferencias de stock entre sucursales** *(P2)*
  - Nueva acción atómica (`TransferStockAction`) y pantalla para mover mercadería de una sucursal origen a una destino, generando un movimiento `OUT` y un `IN` vinculados bajo una misma referencia/remito.

---

## 4. Precios, rentabilidad y reportes

- [ ] **Actualización masiva de precios e historial** *(P1)*
  - Aplicar aumentos o descuentos porcentuales masivos filtrando por proveedor, categoría o selección manual.
  - Mostrar vista previa del impacto antes de confirmar y guardar un registro histórico de cambios de precio (`price_changes` o `product_price_history`).
- [ ] **Costo histórico y métricas de rentabilidad** *(P2)*
  - Guardar `unit_cost` desnormalizado en `sale_items` al momento de crear la venta (igual que `unit_price`).
  - Incorporar margen y ganancia estimada en `app/Actions/Dashboard/GetDashboardMetricsAction.php`.
- [ ] **Filtros en el Dashboard** *(P2)*
  - Permitir filtrar KPIs, gráficos y alertas del Dashboard por **sucursal** y **rango de fechas** (hoy, últimos 7 días, mes actual, mes anterior, rango personalizado).
- [ ] **Importación y exportación CSV / Excel** *(P3)*
  - Importar productos y actualizaciones de listas de precios desde planillas de proveedores (con validación y vista previa).
  - Exportar listados de ventas, stock valorizado y movimientos a CSV/XLSX.

---

## 5. Roles, permisos y seguridad operativa

- [ ] **Policies completas por rol (`Admin` vs. `Employee`)** *(P1)*
  - Extender la autorización más allá de `app/Policies/UserPolicy.php` para controlar acciones por dominio:
    - Ocultar costos (`cost`) y reportes de rentabilidad a empleados.
    - Restringir eliminación/anulación de ventas y ajustes manuales de stock a administradores.
    - Restringir administración de sucursales, proveedores, usuarios y aumentos masivos de precios a administradores.
- [ ] **Límite de descuento por rol** *(P3)*
  - Configurar un porcentaje máximo de descuento permitido para `Employee` en ventas (requiriendo rol `Admin` para descuentos mayores).

---

## Orden sugerido de implementación

1. **Fase 1 — Base sólida:** Deuda técnica (stock vs. ledger, numeración segura de ventas) + sucursal por defecto + policies por rol.
2. **Fase 2 — Mostrador y cobros:** Stock visible en ventas + escaneo rápido + medios de pago + apertura/cierre de caja + impresión de comprobante.
3. **Fase 3 — Abastecimiento:** Compras a proveedores + reposición desde alertas + transferencias entre sucursales.
4. **Fase 4 — Gestión comercial:** Actualización masiva de precios + presupuestos + cuenta corriente de clientes.
5. **Fase 5 — Analítica y escala:** Costo histórico y rentabilidad + filtros en Dashboard + búsqueda remota en POS + importación/exportación CSV/Excel.
