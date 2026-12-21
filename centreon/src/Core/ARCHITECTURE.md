# src/Core architecture

Hexagonal architecture, served by the legacy kernel (`config/`) under `/api/{version}`.
Terms: see the PHP glossary.
Decisions: ADRs whose scope includes `Core` (files `NNNN-core-*.md`); `APIP` and `Legacy` ADRs do not apply here.

## Contexts

One folder per context: `src/Core/<Context>/`. `Common/` holds the shared building blocks.
`src/Core/{Application,Domain,Infrastructure}/` is an older layer-first layout (`Configuration`,
`RealTime`, `Platform`).

## Layers

| Layer             | Content                                                                                                                                    |
| ----------------- | ------------------------------------------------------------------------------------------------------------------------------------------ |
| `Domain/`         | `Model/` (entities, `New<Entity>` for creation), sometimes `Exception/`                                                                    |
| `Application/`    | `UseCase/<UseCase>/` (use case, request, response, presenter interface), `Repository/` (`Read*`/`Write*RepositoryInterface`), `Exception/` |
| `Infrastructure/` | `API/<UseCase>/` (or `Api/`; controller, presenter, `*Route.yaml`, JSON schema), `Repository/` (`Db*`), `Configuration/symfony.yaml`       |

No deptrac config checks the layers inside `src/Core`: their boundaries are enforced in review only.

## Request flow

Controller (`Infrastructure/API/<UseCase>/`) → use case (`Application/UseCase/<UseCase>/`)
→ `Read*`/`Write*RepositoryInterface` → `Db*Repository` (`Infrastructure/Repository/`)
→ presenter (`Infrastructure/API/<UseCase>/`) builds the response.

- No bus, no middleware: the use case opens its own transaction.
- Logging: the use case logs nothing and hands the failure to the presenter in an `ErrorResponse`; the presenter
  logs through `Adaptation\Log` ([ADR-0016](../../doc/php/adr/0016-core-log-src-core-through-adaptation-logger.md)).
  Use cases and Domain classes that still log predate the rule: align them when touched. A module's `src/Core` uses a `ModuleLogChannel`.
- OnPrem and SaaS can have separate presenters and schemas (`*OnPremPresenter`, `*SaasPresenter`).
- Routes: `*Route.yaml` and `#[Route]` on `*Controller.php`, loaded by `config/routes/centreon.yaml`.
- Service wiring: `config/packages/Centreon.yaml`, plus the context's `Infrastructure/Configuration/symfony.yaml`.

## Rules

- A new `json_encode()` / `json_decode()` call passes `JSON_THROW_ON_ERROR`; an existing call gets the flag only once
  its callers no longer rely on a `false` or `null` result (enforced in review only).
- A new repository file extends `Core\Common\Infrastructure\Repository\DatabaseRepository`, never
  `AbstractRepositoryRDB` or `AbstractRepositoryDRB`, which hand over a `\PDO`; a new method keeps its class's `extends`.
- A new method that returns several objects returns them in an `App\Shared\Domain\Collection` built with the class of
  its items, never in an array; no new `ObjectCollection` subclass. Arrays of scalars or enums stay arrays (not yet
  enforced by a tool).
- A new throw of a Domain or Application exception builds it through a named static factory of its context's exception
  class (`HostGroupException::errorWhileDeleting()`), never with `new` and a message written at the throw site.
  `RepositoryException` is built with `new` ([ADR-0029](../../doc/php/adr/0029-core-make-src-core-repositories-throw-repository-exception.md)).
- A Domain object carries no API format: no method that returns or reads a request or response shape
  (`toArray()`, `jsonSerialize()`, an API field name), no new `JsonSerializable` implementation. The presenter maps
  the use case's response. `Endpoint` and the `ValueObjectInterface` implementations keep theirs until touched.
- A new fetch of a set is named `find*` and returns an empty set when nothing matches; a new `get*` declares the
  exception it throws when the object is missing in its `@throws`; a port or service method that fetches follows the
  repository names (`RepositoryFetchNamingRule` checks repositories only).

## Guides

- [Database access](../../doc/php/guide/database.md): applying the database ADRs outside `src/App`.
- [Logging](../../doc/php/guide/logging.md): which logger, channel and level; authentication events.
- [Authentication providers](../../doc/php/guide/auth-provider.md): SAML, OpenID Connect, Web SSO and LDAP configuration and logout.
- [Testing](../../doc/php/guide/testing.md): framework, placement, doubles, which test proves what.

## Tests

| Suite       | Path                                    | Command                           |
| ----------- | --------------------------------------- | --------------------------------- |
| Unit        | `tests/php/Core/`, mirroring `src/Core` | `composer test`                   |
| Integration | `tests/php/Core/Integration/`           | `composer test:core` (needs a DB) |

Run: [`tests/php/README.md`](../../tests/php/README.md). Write: [testing guide](../../doc/php/guide/testing.md).

## Checks

`composer stan:core`, `composer cs:core`, `composer rector:core`.

## Review

A design or style gap that no ADR and no rule above covers is a suggestion with a follow-up ticket, never a blocker: a
rewrite of existing code belongs in its own refactor.

## Definition of done

A change is done when the checks above and `composer test` pass. When it touches a repository or
another database access, `composer test:core` passes too.
