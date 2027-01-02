# CI & Pre-PR Verification Rules

Before committing final changes or creating/updating a Pull Request, ALWAYS run the full local CI verification suite:

```bash
composer run ci:check
```

This runs:
1. `pnpm run lint:check` (ESLint)
2. `pnpm run format:check` (Prettier)
3. `pnpm run types:check` (TypeScript)
4. `composer types:check` (PHPStan / Larastan)
5. `composer test` (`php artisan config:clear`, `composer lint:check` / Pint, and `php artisan test --compact`)

Additionally, when frontend files (`resources/js/**`, `resources/css/**`, `resources/views/**`) were modified, also verify the production build:

```bash
pnpm run build
```

## Fixing Failures

- **Prettier (`pnpm run format:check`)**: run `pnpm run format`.
- **ESLint (`pnpm run lint:check`)**: fix reported issues (or run `pnpm run lint`).
- **Pint (`composer lint:check`)**: run `vendor/bin/pint --dirty --format agent` or `composer lint`.
- **PHPStan / TypeScript / Pest**: resolve all reported errors before pushing.

## Environment Note

If `php artisan test --compact` cannot connect to the local PostgreSQL test database inside a restricted sandbox, run the remaining static checks (`pnpm run lint:check`, `pnpm run format:check`, `pnpm run types:check`, `composer lint:check`, `composer types:check`, `pnpm run build`) and run `composer run ci:check` with database access enabled (or explicitly report if tests could not reach the DB) before opening the PR.
