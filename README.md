# Saporo Store

Aplicación web para la gestión integral de comercio minorista y multi-sucursal: catálogo de productos y categorías, control de inventario por sucursal, clientes, proveedores, compras, ventas y actualización masiva de precios.

Construida con **Laravel 13**, **Inertia.js v3 + React**, **Tailwind CSS v4** y **PostgreSQL**.

## Desarrollo local

```bash
composer run setup
php artisan passport:keys
composer run dev
```

Para ejecutar tests y controles de calidad:

```bash
composer run test
composer run types:check
```

## Servidor MCP (Integración con IA)

Saporo Store expone un servidor **MCP (Model Context Protocol)** remoto protegido con **OAuth 2.1** (Laravel MCP + Laravel Passport) que permite conectar clientes de IA compatibles (Claude, ChatGPT, Cursor, etc.) directamente a tu tienda.

### Qué permite hacer

- **Consultas de solo lectura:** contexto de la tienda (sucursales, categorías, proveedores), búsqueda de productos y clientes, y resumen de stock / alertas de stock bajo.
- **Operaciones masivas seguras:** creación y actualización en lote de categorías, proveedores, clientes, productos, stock, movimientos de inventario, ajuste porcentual de precios e importación de compras a proveedores (máximo 100 ítems por llamada).
- **Prompts guiados:** flujos preconfigurados para importar catálogos (`import_catalog`), clientes (`import_customers`) y facturas de proveedores (`import_supplier_invoice`).

### Seguridad y permisos

- **Autenticación OAuth 2.1:** el usuario inicia sesión con su cuenta normal de Saporo Store y aprueba el acceso en la pantalla de consentimiento. No requiere generar API keys manualmente.
- **Mismos permisos que la web:** cada acción respeta las políticas y roles del usuario autenticado (por ejemplo, un usuario `employee` no puede ver costos ni ejecutar acciones reservadas a `admin`).
- **Simulación por defecto (`dry_run: true`):** todas las herramientas de escritura simulan los cambios primero para que la IA muestre el resumen de creaciones, actualizaciones y errores; solo se aplican cambios reales tras confirmación explícita (`dry_run: false`).

### Cómo conectarse

1. En tu cliente de IA (por ejemplo **Claude** en *Settings → Connectors → Add custom connector*, **ChatGPT** en *Settings → Apps & Connectors*, o **Cursor**), agrega un servidor MCP remoto (*Streamable HTTP*) apuntando a:

   ```text
   https://<tu-dominio>/mcp/store
   ```

2. Haz clic en **Conectar**. El cliente descubrirá automáticamente los endpoints OAuth 2.1 (`.well-known/oauth-*`), abrirá el login de Saporo Store y te pedirá confirmar el acceso en la pantalla de autorización.
3. Una vez autorizado, ya puedes pedirle a la IA consultar datos o realizar cargas masivas sobre tu tienda.

### Pruebas en local con MCP Inspector

Con el entorno local corriendo (`composer run dev` en `http://localhost:8000`), ejecuta:

```bash
php artisan mcp:inspector /mcp/store
```

Esto abre la interfaz de **MCP Inspector** para probar el flujo OAuth 2.1, listar las 12 tools y los 3 prompts, y ejecutar llamadas directamente contra tu base local.

### Notas de despliegue en producción

- Configurar `APP_URL` con **HTTPS**.
- Ejecutar las migraciones (`php artisan migrate --force`).
- Generar las claves de Passport una única vez (`php artisan passport:keys`) o definirlas mediante las variables de entorno `PASSPORT_PRIVATE_KEY` y `PASSPORT_PUBLIC_KEY`.
