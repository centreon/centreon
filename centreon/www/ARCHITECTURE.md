# Legacy architecture

Procedural PHP pages (`www/`) and early Symfony code (`src/Centreon*`, …), served by the legacy kernel
(`config/`). Terms: see the PHP glossary.
Decisions: ADRs whose scope includes `Legacy` (files `NNNN-legacy-*.md`); `APIP` and `Core` ADRs do not apply here.

## Zones

| Path                                                    | Content                                                                              |
| ------------------------------------------------------- | ------------------------------------------------------------------------------------ |
| `www/include/<menu>/`                                   | Pages (Smarty `*.ihtml` templates, HTML_QuickForm forms)                             |
| `www/class/`                                            | Legacy classes (`CentreonDB`, `Centreon*.class.php`)                                 |
| `www/api/`                                              | Legacy REST API v1 (`index.php`; webservices in `www/api/class/`)                    |
| `www/class/centreon-clapi/`                             | CLAPI (`bin/centreon`): no business validation, can leave objects invalid            |
| `www/widgets/`                                          | Dashboard widgets                                                                    |
| `www/install/php/`                                      | Install and upgrade scripts (`Update-<version>.php`)                                 |
| `lib/`                                                  | Legacy library classes                                                               |
| `src/Centreon/`, `src/CentreonLegacy/`, `src/Centreon*` | Symfony services, controllers and webservices                                        |
| `src/Security/`                                         | Legacy authentication services                                                       |
| `src/Utility/`, `src/EventSubscriber/`                  | Shared helpers and legacy kernel event subscribers                                   |
| `src/Adaptation/`                                       | Logging and database wrappers shared with `src/Core` (see glossary:adaptation-layer) |

## Request flow

- Pages: `www/main.php?p=<topology_page>` → `main.get.php` resolves the page in the `topology` table
  → includes its `topology_url` file under `www/include/`.
- API v1: `www/api/index.php` → webservice class in `www/api/class/`.
- Symfony routes: `config/routes/Centreon/*.yaml` → controllers in `src/Centreon/Application/Controller/`,
  under `/api/{version}`.

## Rules

- A new `json_encode()` / `json_decode()` call passes `JSON_THROW_ON_ERROR`; an existing call gets the flag only once
  its callers no longer rely on a `false` or `null` result (enforced in review only).
- A new repository file extends `Core\Common\Infrastructure\Repository\DatabaseRepository`, never
  `AbstractRepositoryRDB`, `AbstractRepositoryDRB` or `ServiceEntityRepository`, which hand over a `\PDO`; a new method
  keeps its class's `extends`.

## Guides

- [Database access](../doc/php/guide/database.md#2-legacy-code): applying the database ADRs in legacy code;
  [transactions](../doc/php/guide/database.md#4-transactions).
- [HTML escaping](../doc/php/guide/html-escaping.md): escaping values in `www/` output, per context.
- [Logging](../doc/php/guide/logging.md): which logger, channel and level; upgrade scripts.
- [Logging pipeline](../doc/php/guide/logging-pipeline.md): the `Adaptation\Log` bridge.
- [Testing](../doc/php/guide/testing.md): framework, placement, doubles, which test proves what.
- [Upgrade](../doc/php/guide/upgrade.md): shipping a schema or data change; legacy `Update-<version>.php` scripts.

## Tests

| Suite | Path                                                                               | Command         |
| ----- | ---------------------------------------------------------------------------------- | --------------- |
| Unit  | `tests/php/{Centreon,CentreonLegacy,CentreonRemote,Security,…}/`, `tests/php/www/` | `composer test` |

Run: [`tests/php/README.md`](../tests/php/README.md). Write: [testing guide](../doc/php/guide/testing.md).

## Checks

`composer stan:legacy`, `composer cs:legacy`, `composer rector:legacy` (all three: `composer legacy:check`).
`src/Adaptation/`: the `src/App` checks instead — `composer stan:new`, `composer cs:new`, `composer rector:new`
(`new` sets of `phpstan.new.neon`, `.php-cs-fixer.conf.php`, `rector.conf.php`); no deptrac.
`tests/php/Adaptation/`: `composer cs:new`, `composer rector:new`, PHPStan through `composer stan:core`.

## Review

No architecture, naming or style finding that no ADR and no rule above covers.

## Definition of done

A change is done when `composer legacy:check` and `composer test` pass; for `src/Adaptation/` and
`tests/php/Adaptation/`, the checks above replace `composer legacy:check`.
