# Project Rules Index

Before entering plan mode or creating/editing files, read every rule file whose globs match the paths in scope.

| Rule File | Applies To (Globs) | Summary |
| :--- | :--- | :--- |
| [ci-checks.md](ci-checks.md) | `**/*` | Mandatory `composer run ci:check` (ESLint, Prettier, TypeScript, PHPStan, Pint, Pest) and frontend build verification before committing or opening a PR. |
| [ui-design.md](ui-design.md) | `resources/js/**`, `resources/css/**`, `resources/views/**` | Saporo Tienda visual identity, OKLCH design tokens, typography, surfaces, tables, and accessibility standards. |
