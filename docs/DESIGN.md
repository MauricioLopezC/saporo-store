# Saporo Tienda — Guía de Diseño e Identidad Visual

Fuente de verdad para la identidad visual, tokens y convenciones de interfaz de **Saporo Tienda**. Todas las pantallas nuevas y existentes deben respetar este sistema para mantener coherencia visual, legibilidad y accesibilidad en modo claro y oscuro.

---

## 1. Personalidad de marca

- **Estética:** operativa, clara y sobria, pensada para gestión comercial diaria (ventas, caja, inventario, compras y sucursales).
- **Color insignia:** petróleo / teal (`--primary`) sobre lienzos neutros levemente tintados (`--background`) que permiten que las tarjetas (`--card`) se eleven de forma natural mediante sombras en capas.
- **Principio clave:** la jerarquía se logra con superficie, tipografía y espaciado — no saturando de color ni bordes pesados.

---

## 2. Paleta de color y tokens (`resources/css/app.css`)

Todos los colores están definidos en **OKLCH** en `:root` (claro) y `.dark` (oscuro).

| Token | Rol | Uso principal |
| :--- | :--- | :--- |
| `--background` | Lienzo principal | Fondo de página (`bg-background`) |
| `--card` | Superficie elevada | Tarjetas, paneles, contenedores de formularios (`bg-card`) |
| `--primary` | Marca (petróleo/teal) | CTAs principales, enlace/ítem activo, foco (`bg-primary`, `text-primary`) |
| `--secondary` / `--muted` | Superficies de apoyo | Encabezados de tabla, badges neutros, contenedores secundarios |
| `--accent` | Resalte suave de marca | Estados activos del sidebar y elementos destacados |
| `--destructive` | Peligro / stock crítico | Errores, eliminaciones, alertas de stock bajo |
| `--warning` | Aviso informativo | Avisos de demo, alertas no críticas |
| `--border` / `--input` | Delimitación | Bordes con contraste suficiente en ambos temas |
| `--chart-1` .. `--chart-5` | Visualización de datos | Gráficos de Recharts (petróleo, esmeralda, ámbar, terracota, índigo) |

### Reglas de color
- **Nunca** usar colores hex/RGB arbitrarios en páginas ni componentes (ej. `bg-[#1b1b18]`, `bg-[#FDFDFC]`). Usar siempre tokens semánticos de Tailwind (`bg-background`, `bg-card`, `text-foreground`, `text-muted-foreground`, `text-primary`, etc.).
- **No usar solo el color** para comunicar estados (éxito, error, alerta, stock crítico): acompañar siempre con ícono y/o texto descriptivo (WCAG 1.4.1).
- Al mezclar colores en CSS usar `color-mix(in oklab, ...)` y en degradados usar el token progresivo `var(--in-oklab)` — nunca `in oklch` con neutros.
- Mantener contraste mínimo **4.5:1** en texto normal y **3:1** en texto grande, íconos, bordes de inputs y thumb del scrollbar.

---

## 3. Tipografía

- **Encabezados (`h1`–`h4`, títulos de marca):** `Instrument Sans` (`--font-heading`, `font-heading`), con `text-wrap: balance`.
- **Cuerpo, formularios y datos:** `Inter Variable` (`--font-sans`, `font-sans`), `line-height: 1.5`, párrafos con `text-wrap: pretty`.
- **Números, montos, stock y porcentajes:** aplicar siempre `tabular-nums` para alinear columnas y KPIs.
- **Códigos (SKU, N° de venta):** `font-mono text-xs`.
- **No fijar `height` en elementos con texto** (botones, badges, tabs, inputs): preferir `min-h-*` + padding vertical para soportar zoom al 200% y ajustes de espaciado de texto sin recortes (WCAG 1.4.12).

---

## 4. Utilidades de identidad (`resources/css/app.css`)

| Clase | Propósito |
| :--- | :--- |
| `.saporo-card` | Elevación en capas (`--shadow-card`) para tarjetas y superficies principales. Ya aplicada en `Card`. |
| `.saporo-card-interactive` | Elevación con transición suave al hover (`--shadow-card-hover`) para tarjetas KPI o interactivas. |
| `.saporo-brand-mark` | Emblema de marca con degradado `in oklab`, brillo interior sutil y `corner-shape: squircle` progresivo. |
| `.saporo-ambient-bg` | Fondo ambiental con brillo radial superior y trama sutil de puntos (usado en Welcome y pantallas de Auth). |
| `.saporo-table-scroll` | Contenedor con scroll horizontal, `scrollbar-color` del tema y `thead` sticky. |

---

## 5. Arquitectura de pantallas y patrones UI

### Shell de aplicación
- **Sidebar (`app-sidebar.tsx` / `nav-main.tsx`):** ítems agrupados por área operativa en español (*General*, *Operaciones*, *Catálogo e inventario*, *Administración*). El ítem activo usa fondo `--sidebar-accent`, ícono en `--sidebar-primary` e indicador vertical izquierdo.
- **Header (`app-sidebar-header.tsx`):** barra superior `sticky top-0` con fondo translúcido (`bg-background/85 backdrop-blur-md`), `SidebarTrigger`, separador vertical y `Breadcrumbs`.
- **Pantallas públicas y Auth (`welcome.tsx`, `auth-simple-layout.tsx`):** fondo `.saporo-ambient-bg` + tarjeta centrada `.saporo-card` con `.saporo-brand-mark` y nombre *Saporo Tienda*.

### Encabezado de página interna
- Título `h1` (`text-xl` o `text-2xl font-semibold tracking-tight`) + subtítulo breve en `text-sm text-muted-foreground`.
- Acciones principales alineadas a la derecha (`flex-wrap items-center gap-2`), con máximo un botón `variant="default"` por vista y acciones secundarias en `variant="outline"`.

### Tarjetas KPI
- Usar `Card` con `.saporo-card-interactive`.
- Incluir un badge de ícono tintado (`size-8 rounded-lg`, ej. `bg-primary/10 text-primary`) junto al título.
- Valor principal en `text-2xl font-bold tracking-tight tabular-nums`.

### Tablas de datos
- Envolver siempre en un contenedor desplazable accesible cuando pueda desbordar:
  ```tsx
  <div tabIndex={0} role="region" aria-label="Descripción de la tabla" className="saporo-table-scroll">
    <table className="w-full text-sm">...</table>
  </div>
  ```
- Encabezados (`th`) compactos, claros (`text-xs font-semibold tracking-wide text-muted-foreground uppercase`) y alineados al tipo de dato (`text-right` para montos y cantidades).
- Filas con `transition-colors hover:bg-muted/40`.

---

## 6. UI nativa del navegador, accesibilidad e impresión

- **Modo claro/oscuro:** declarado con `<meta name="color-scheme" content="light dark">` en `app.blade.php` y sincronizado en `:root` / `.dark`.
- **Controles nativos:** `accent-color: var(--primary)`, `textarea { resize: vertical }`, validación visual diferida con `:user-invalid` (nunca `:invalid` en carga inicial).
- **Scrollbars:** usar `scrollbar-color` con tokens `--scrollbar-thumb` / `--scrollbar-track` (contraste ≥ 3:1) y mantener `scrollbar-width: auto` para preservar el área táctil/de agarre.
- **Accesibilidad:** respetar `forced-colors: active` (bordes visibles cuando se eliminan sombras) y `prefers-reduced-motion: reduce`.
- **Impresión:** no romper las reglas `@media print` en `resources/css/app.css` que ocultan el sidebar y header al imprimir comprobantes de venta.
