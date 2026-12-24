# Architecture

## Backend (PHP)

- Zones: App (`src/App/`, DDD + CQRS on API Platform), Core (`src/Core/`, hexagonal), legacy
  (`www/` procedural pages and REST API, `lib/`, `src/Centreon*`, `src/Security`, `src/Adaptation`, …).
- Stack: Symfony, API Platform, Symfony Messenger, Doctrine DBAL (no ORM), Doctrine Migrations;
  tests with PHPUnit. Versions: `composer.json`.
- New endpoints go in `src/App`, served under `/api`.
- `src/App/Shared/`: building blocks also used by Core and legacy (`#[Sensitive]`, `Assert`,
  `DatabaseTLSResolver`).
- Details: [src/App/ARCHITECTURE.md](src/App/ARCHITECTURE.md), [src/Core/ARCHITECTURE.md](src/Core/ARCHITECTURE.md),
  [www/ARCHITECTURE.md](www/ARCHITECTURE.md) (legacy).
- Quality tools, their scopes and the custom rules they check: [php-tools/README.md](../php-tools/README.md).

### Kernels

| Kernel                                      | Config        | Console           | Serves                                                              |
| ------------------------------------------- | ------------- | ----------------- | ------------------------------------------------------------------- |
| `App\Shared\Infrastructure\Symfony\Kernel`  | `config.new/` | `bin/console.new` | `/api` (API Platform), `/api/latest` aliases of migrated operations |
| `App\Kernel` (`src/App/Kernel.php`, legacy) | `config/`     | `bin/console`     | `/api/{version}` (`src/Core`, `src/Centreon*`), `/authentication/*` |

- Entry point: `api/index.php` boots the new kernel.
- Routes the new kernel does not match are forwarded to the legacy kernel
  (`src/App/Shared/Infrastructure/Legacy/ForwardLegacyRoutesListener.php`).

### Tests

- PHP tests: `tests/php/`, mirroring `src/`. Run: [`tests/php/README.md`](tests/php/README.md). Write: [testing guide](doc/php/guide/testing.md).

### Rules

- A query is built with the query builder of its connection, every value is a bound parameter, never
  concatenated or interpolated; an identifier (column, table, sort order) comes from an allowlist, and a value bound to a
  `LIKE` escapes `%`, `_` and `\`. Only a statement the builder cannot express is a literal SQL string, its values
  still bound: an upsert or a recursive CTE, any `UNION` or CTE with the `ConnectionInterface` builder, and in a legacy
  upgrade script DDL and a joined `UPDATE` or `DELETE`. Examples: [database guide](doc/php/guide/database.md).

### Review

- An ADR applies only to the code of its scope (`APIP`, `Core`, `Legacy`); a breach of it in that code blocks.
  "Enforced in review" names who enforces a rule, not a lower severity.
- A runtime bug, a security or data-integrity problem, a CI failure or a missing test for the change
  blocks in every backend zone.
- Any other finding is graded by the layer file's § Review.

## Frontend (React / TypeScript)

- App: `www/front_src/src/`. Shared packages: `packages/` (`@centreon/ui`, `@centreon/ui-context`,
  `@centreon/js-config`).
- Stack: React, MUI, Jotai, TanStack Query, Tailwind, built with Rspack. Versions: `package.json`.
- pnpm workspace (`pnpm-workspace.yaml`).
- Details: [www/front_src/ARCHITECTURE.md](www/front_src/ARCHITECTURE.md).

## Cross-stack tests

API tests (Bruno): [`tests/api/`](tests/api/README.md). E2E (Cypress): `tests/e2e/`. Performance: `tests/performance/`.

## CI

[`.github/workflows/web.yml`](../.github/workflows/web.yml), at the repository root; `packages/ui` also runs
[`.github/workflows/centreon-ui.yml`](../.github/workflows/centreon-ui.yml).
