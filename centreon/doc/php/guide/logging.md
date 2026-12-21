# Logging — writing a log call

Which logger to use, on which channel, at which level, and how to keep secrets out of the logs. How the records are enriched and routed: [`logging-pipeline.md`](logging-pipeline.md). Where they land and how to read them: [`logging-operations.md`](logging-operations.md).

## Rules

- **`src/App`** logs a failure once, from the Infrastructure ([ADR-0055](../adr/0055-apip-log-only-from-the-src-app-infrastructure-layer.md)). A command or query handler failure needs no log call: `LoggingMiddleware` logs every `command.bus` / `query.bus` dispatch. `event.bus` has none: an event-handler failure is logged as the firing command's failure, except for a `DeliveredAfterCommitInterface` event, handled after that log and left to the `request` channel. Inject a `Psr\Log\LoggerInterface`; for a dedicated channel, `#[Autowire(service: 'monolog.logger.<channel>')]`.
- **`src/Core`** logs only from its Infrastructure layer, through the `Adaptation\Log` factories: a use case and a Domain class log nothing, a use case hands its failure and the business context to the presenter in an `ErrorResponse`, and the presenter logs it; a repository throws a `RepositoryException` and never logs. See [`src/Core` request flow](../../../src/Core/ARCHITECTURE.md#request-flow) ([ADR-0016](../adr/0016-core-log-src-core-through-adaptation-logger.md)).
- **Legacy code** logs through `Adaptation\Log\Logger::create()` or a dedicated facade ([ADR-0017](../adr/0017-legacy-log-legacy-code-through-adaptation-logger.md)).
- **In `src/Core` and legacy, never log** through `Centreon\Domain\Log\*` (`Logger`, `LoggerTrait`), `CentreonLog`, `CentreonUserLog`, `ExceptionLogger`, `error_log()` or an autowired `LoggerInterface`: they skip the masking and the exception formatting. Existing calls stay until the line is touched.
- **A secret** a command or query carries is marked `#[Sensitive]` ([ADR-0026](../adr/0026-apip-mark-every-secret-sensitive.md)). A direct log call logs identifiers, never the object that carries a secret.
- **The context** (second argument) carries identifiers and other non-secret scalars: never a secret, a raw form or request array, or a whole DTO.
- **Pass an exception** under the `exception` key of the context, never in the message nor its `getMessage()`: the pipeline formats its whole `previous` chain. For a `BusinessLogicException`, such as a `RepositoryException`, also spread its `getBusinessContext()` into the context: the formatter does not log it.
- **Never put a secret in an exception message**: the message chain is logged unmasked. `Webmozart\Assert\Assert::*` puts the rejected value in its default message, and a `%s` in a custom message receives it too: on a secret, pass a message of your own without `%s`. A method added to `App\Shared\Domain\Assert\Assert` takes an optional `$message` for the same reason; `ipOrHostname()` has none, so never call it on a secret.

## Channels

- Core channels: [`LogChannelEnum`](../../../src/Adaptation/Log/Enum/LogChannelEnum.php). Free-form technical messages go to `WEB` (`prod.web.log`).
- A module opens its own file with [`ModuleLogChannel`](../../../src/Adaptation/Log/Channel/ModuleLogChannel.php): `Logger::create(new ModuleLogChannel('gadget'))`. The slug is validated at construction; an invalid one throws `LoggerException`.
- Dedicated facades fix the schema and the level of an event: `LoggerAuthentication`, `LoggerPassword`, `LoggerToken`, `LoggerUpgrade` in [`src/Adaptation/Log/`](../../../src/Adaptation/Log/). Add a new `Logger<Channel>` only when the channel feeds an automated consumer that needs a stable schema, or carries a lifecycle (start / step / success / failure).
- A facade is a `final` singleton with no interface: a test swaps its instance by reflection around a recording `LoggerInterface`, as `LoginTest` does.

## Levels

- `warning`: an expected rejection (refused login, invalid input → HTTP 4xx). `error` / `critical`: a technical failure.
- In production, the Symfony kernel's `prod.web.log` keeps a request's records only when one reaches `error`: a lone `warning` leaves no line there. See [`logging-operations.md`](logging-operations.md#what-gets-written).

## Secrets

- `#[Sensitive]` ([`Sensitive`](../../../src/App/Shared/Domain/Logging/Attribute/Sensitive.php)) is read only for the bus payload, where the message class is known:
  - on a property: that property; on an accessor: the property its name exposes (`getX` → `x`);
  - on a class: not enough alone ([ADR-0026](../adr/0026-apip-mark-every-secret-sensitive.md)): also mark each property that holds it.
- Every other context key is matched against [`SensitiveKeywordDenylist`](../../../src/App/Shared/Infrastructure/Logging/SensitiveKeywordDenylist.php) by substring, so `password_changed_at` is masked too. This over-masking is deliberate: do not narrow the list, mark the field.
- PHP's `#[\SensitiveParameter]` is no substitute: it only redacts stack traces.
- No personal data or secret in a message: `prod.access.log` and `prod.upgrade.log` are shipped to SIEM pipelines.

## Authentication events

How the providers work: [`auth-provider.md`](auth-provider.md).

- **Security event** (login success or failure, logout, token refresh, 401, 403) → [`LoggerAuthentication`](../../../src/Adaptation/Log/LoggerAuthentication.php), channel `authentication`. Its context shape (`event`, `status`, `user_id`, `ip_address`, `provider`) is a contract for SIEM and fail2ban: never add top-level keys around it.
- **Technical trace** of the same failure (IdP response, decode error, stack trace) → `Logger::create(LogChannelEnum::WEB)`. Never the same event on both channels.
- One decision point, one call: log `loginFailure` where the login is refused, just before the throw.
- `loginFailure` and `tokenRefreshFailure` are `WARNING`, not `ERROR`.
- `$userId` is `null` until the contact is resolved; never a fake `0`. `$provider` is an `AuthProviderEnum` case, never a string.
- `loginSuccess` for OpenID, SAML and WebSSO is emitted once by the `Login` use case; local and LDAP success is logged by the legacy `centreonAuth` path.
- Example: [`WebSSO`](../../../src/Core/Security/Authentication/Infrastructure/Provider/WebSSO.php).

## Upgrade scripts

A legacy `Update-<version>.php` script logs through [`LoggerUpgrade`](../../../src/Adaptation/Log/LoggerUpgrade.php), as set in the [upgrade guide](upgrade.md#legacy-upgrade-scripts). A new database change is a Doctrine migration, which the engine logs ([ADR-0076](../adr/0076-legacy-write-database-changes-as-checked-and-logged-doctrine-migrations.md)).

- One action, one `info($version, …)` before it and one after. A skip branch logs too: it proves the script is re-entrant.
- The step bracket (`UpdateCommandHandler::runStep`, `DbWriteUpdateRepository::executeStep`) logs `step`, `stepCompleted` and the `php_script` `stepFailure`; the flow logs `start`, `success`, `failure`. A script only emits `stepFailure` for `php_script_rollback`.
- `warning($version, …, $e)` for a degraded but non-fatal outcome, with the throwable when decided in a `catch`.
- An action that writes a [secret](../glossary.md#secret) wraps its own database calls in a local `try/catch` and throws a generic message with no `previous`, before the script's global `catch` chains one, and logs no throwable: a driver message can quote the value, as a duplicate-key error does.

A Doctrine migration logs through the engine, its lines read as one with `LoggerUpgrade`'s: see the [upgrade guide](upgrade.md#rules).
