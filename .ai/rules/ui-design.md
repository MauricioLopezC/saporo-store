# UI & Visual Identity Rules — Saporo Tienda

Applies to: `resources/js/**`, `resources/css/**`, `resources/views/**`

Full reference: `docs/DESIGN.md`.

## Mandatory Rules

1. **Use semantic design tokens only**
   - Always use the OKLCH CSS variables / Tailwind theme tokens defined in `resources/css/app.css` (`bg-background`, `bg-card`, `text-foreground`, `text-muted-foreground`, `bg-primary`, `text-primary`, `border-border`, `text-destructive`, etc.).
   - Never hardcode hex/RGB/HSL colors in JSX or Blade templates.
   - Every new screen or component must look cohesive in both light and dark mode (`.dark`).

2. **Preserve Saporo Tienda brand surfaces & typography**
   - Reuse existing primitives in `resources/js/components/ui/` (`Card`, `Button`, `Badge`, `Input`, `Dialog`, `Select`, etc.) instead of inventing ad-hoc styles.
   - Reuse `.saporo-card`, `.saporo-card-interactive`, `.saporo-brand-mark`, `.saporo-ambient-bg`, and `.saporo-table-scroll` from `resources/css/app.css` where they fit.
   - Keep headings (`h1`–`h4`) on `font-heading` (`Instrument Sans`) and body/UI on `font-sans` (`Inter Variable`).
   - Always add `tabular-nums` to monetary values, counts, stock quantities, and percentages, and `font-mono text-xs` to SKUs and sale numbers.
   - Never set fixed `height` (`h-*`) on text-bearing controls (buttons, badges, inputs, tabs); use `min-h-*` with vertical padding so text never clips at 200% zoom or increased text spacing.

3. **Keep navigation, headers, and tables consistent**
   - New sidebar entries belong in the appropriate Spanish operational group in `resources/js/components/app-sidebar.tsx` (*General*, *Operaciones*, *Catálogo e inventario*, *Administración*) with existing permission guards.
   - Page headers should have a concise `h1` + muted subtitle on the left, and action buttons on the right (at most one primary `Button`, secondary actions as `variant="outline"`).
   - Wrap data tables in a keyboard-scrollable region (`tabIndex={0}`, `role="region"`, `aria-label="..."`, `className="saporo-table-scroll"`) and right-align numeric columns.

4. **Follow Modern Web Guidance & Accessibility**
   - Never convey status (error, warning, critical stock, success) by color alone—pair color with an icon and/or clear text label, and mark decorative icons with `aria-hidden="true"`.
   - Use `color-mix(in oklab, ...)` for dynamic color mixing and `var(--in-oklab)` for gradients (never `in oklch` with neutrals).
   - Keep `scrollbar-width: auto` (do not use `thin`/`none`) and preserve `forced-colors`, `prefers-reduced-motion`, and `@media print` rules in `resources/css/app.css`.
   - When adding non-trivial HTML/CSS/client-side UI patterns (dialogs, popovers, selects, animations, tables, forms), consult the `modern-web-guidance` skill first.
