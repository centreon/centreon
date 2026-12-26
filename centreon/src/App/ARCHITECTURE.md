# src/App architecture

DDD + CQRS on API Platform, served by the new kernel (`config.new/`) under `/api`.
Terms: see the PHP glossary.
Decisions: ADRs whose scope includes `APIP` (files `NNNN-apip-*.md`);
`Core` and `Legacy` ADRs do not apply here.

## Bounded contexts

One folder per bounded context: `src/App/<BoundedContext>/`. `Shared/` holds technical
cross-context building blocks only (buses, kernel, DBAL, legacy bridges); never business logic.
`src/App/Kernel.php` is the legacy kernel: see [`www/ARCHITECTURE.md`](../../www/ARCHITECTURE.md).

Allowed dependencies between contexts: `ruleset` in `deptrac_bc.yaml`.

## Layers

| Layer             | Content                                                                                                               |
| ----------------- | --------------------------------------------------------------------------------------------------------------------- |
| `Domain/`         | `Model/` (`Aggregate/` in older contexts), `Event/`, `Factory/`, `Repository/` (interfaces), `Service/`, `Exception/` |
| `Application/`    | `Command/`, `Query/` (message + handler), `EventHandler/`, `Service/`                                                 |
| `Infrastructure/` | `ApiPlatform/` (`Resource/`, `State/`), `Dbal/`, `Legacy/`, `Security/`, `Validator/`                                 |

Domain model: aggregate properties `readonly`, except the `AggregateRootId` (`null` until persisted, assigned once:
`id()` throws `MissingIdException` before, the `Dbal/` repository sets it through `DbalRepository::setId()` after the `INSERT`).
A state change is a business method of the aggregate root (`rename()`, `disable()`), never a generic setter: it drops
`readonly` from the property it changes, replaces a value object or calls an inner entity's business method, and leaves
the whole aggregate consistent. Code outside the aggregate reads its inner objects, never changes them. Logic on the
aggregate's own data is a method of its root, not a separate service.
A Domain object carries no API format: no method that returns or reads a request or response shape
(`toArray()`, `jsonSerialize()`, an API field name), no `JsonSerializable`. The ApiPlatform layer maps, in its resources,
DTOs and transformers. A named constructor from Domain values is not an API format.

An aggregate's repository: interface `Domain/Repository/<Aggregate>Repository`, implementation
`Infrastructure/Dbal/Dbal<Aggregate>Repository` extending `DbalRepository`, rows mapped by
`Infrastructure/Dbal/<Aggregate>Transformer`. Flat folders, no `<Aggregate>/` subfolder.

A new fetch of a set is named `find*` and returns an empty `Collection` when nothing matches; a new `get*` declares its
not-found exception in its `@throws`; a port or service method that fetches follows the repository names
(`RepositoryFetchNamingRule` checks repositories only).

Allowed dependencies between layers: `ruleset` in `deptrac_hexa.yaml`. Legacy code (`Core\`,
`Centreon\`, …) is reached only from a `Legacy/` folder under `Infrastructure/`, through the classes listed in its
`skip_violations`. `src/Adaptation` is legacy code too; the `AdaptationLog` layer allowed by
`deptrac_hexa.yaml` and `deptrac_bc.yaml` is a historical exception.
A `Legacy/` adapter implements an interface that exposes no legacy type. Known exception: `Upgrade`'s
`LegacyConnectionFactory` returns `\CentreonDB` to the legacy upgrade scripts. Each file added to a `Legacy/`
folder gets a Jira ticket that sizes its removal.

## Request flow

Write: `Resource/` → processor (`State/`) → `CommandBus` → handler (`Application/Command/`)
→ aggregate via `Domain/Repository/` → `Infrastructure/Dbal/`. The command bus owns the transaction
(`DoctrineTransactionMiddleware`, [ADR-0020](../../doc/php/adr/0020-apip-let-the-command-bus-own-the-transaction.md)):
one command, one DBAL transaction, except a `NonTransactionalCommand` (upgrade commands); writes through `doctrine.dbal.realtime_connection` or a legacy PDO connection are outside it.
Accepted exception to one aggregate per command ([ADR-0014](../../doc/php/adr/0014-apip-one-aggregate-per-command.md)): `POST /configuration/pollers`
also creates the Engine and Broker configurations, through `CreatePollerConfigurationsEventHandler`, in the same transaction.

A handler that changes an aggregate fires its domain event through `App\Shared\Domain\Event\EventBus::fire()`
after the repository call; the aggregate records no events. The activity log (`LogActivityEventHandler`) reads the
events extending the `App\Shared\Domain\Event\Aggregate*` classes (`AggregateCreated`, `AggregateUpdated`, …),
which carry the aggregate: an accepted exception to the message rule below.

Read: `Resource/` → provider (`State/`) → `Domain/Repository/` → `Infrastructure/Dbal/`. No query, no `QueryBus`.

A `Dbal/` repository injects Doctrine's `Connection` (`#[Autowire(service: 'doctrine.dbal.default_connection')]`, or
`doctrine.dbal.realtime_connection` for the realtime database), builds with `createQueryBuilder()`, binds with `setParameter()` or `createNamedParameter()` (`ArrayParameterType` for an
`IN` list) and runs with `executeQuery()` or `executeStatement()`.

`QueryBus` (`Application/Query/`): used by `Upgrade` console commands.

Commands, queries and events carry scalars, arrays, collections and value objects (IDs included), never an aggregate
or an entity: the handler loads what it needs from the ID. Before a route goes asynchronous, its messages drop their
`Collection` (its closures do not serialize) and `PollerCreated` stops carrying its aggregate.

- `Resource/` and `State/` live in `Infrastructure/ApiPlatform/`.
- Buses: `config.new/packages/messenger.yaml`.
- Service wiring: `config.new/services/<bounded_context>.php`.

## Guides

- [Permissions](../../doc/php/guide/permissions.md): implementing and checking permissions, from Domain to Infrastructure.
- [Logging](../../doc/php/guide/logging.md): which logger, channel and level; secrets.
- [Logging pipeline](../../doc/php/guide/logging-pipeline.md): bus middleware, processors, masking.
- [Testing](../../doc/php/guide/testing.md): framework, placement, doubles, which test proves what.
- [Upgrade](../../doc/php/guide/upgrade.md): the legacy update scripts, the migrations and how a platform update runs them.
- [Vault](../../doc/php/guide/vault.md): ordering vault writes around the command-bus transaction.
- [Host custom macros](../../doc/php/guide/host-macros-domain-rules.md): identity, inheritance, overrides and secrets of host macros.

## Tests

| Suite       | Path                                        | Command                                      |
| ----------- | ------------------------------------------- | -------------------------------------------- |
| Unit        | `tests/php/App/` except `*/Infrastructure/` | `composer test:new`                          |
| Integration | `tests/php/App/*/Infrastructure/`           | `composer test:new:integration` (needs a DB) |

Run: [`tests/php/README.md`](../../tests/php/README.md). Write: [testing guide](../../doc/php/guide/testing.md).

## Checks

`composer stan:new`, `composer dep:new`, `composer cs:new`, `composer rector:new`.
API doc: `doc/API/centreon-api.yaml` is generated from the resources ([how](../../doc/API/README.md)); the
`backend-lint` job of `web.yml` fails when the committed file differs.
[Selector](../../doc/php/glossary.md#selector-endpoint) operations set `openapi: false` and stay out of it: no stability
guarantee. They still declare a `security` expression and apply the access scope.

## Review

Also blocks: a layer violation, an aggregate's inner object changed outside its root, a value object that accepts an
invalid state, a mutation persisted without its domain event, a call into legacy code outside an `Infrastructure/Legacy/`
adapter.

## Definition of done

A change is done when the checks above and `composer test:new` pass. When it touches an
`Infrastructure/` folder, `composer test:new:integration` passes too. When it changes an API operation,
`centreon-api.yaml` is regenerated.
