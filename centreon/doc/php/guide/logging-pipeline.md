# Logging — maintaining the pipeline

How a log record is produced, enriched and masked before it reaches a file. For writing a log call: [`logging.md`](logging.md). For the files and their formats: [`logging-operations.md`](logging-operations.md).

## Rules

- Every processor is registered **globally** (no channel tag): platform ones in [`config.new/services/monolog.php`](../../../config.new/services/monolog.php), `ExceptionFormatterProcessor` by `#[AsMonologProcessor]`. Every channel carries the same record shape. Only a field that has no meaning outside one channel takes a channel tag: `UpgradeRunIdProcessor`, on `upgrade`.
- MonologBundle runs processors by tag `priority` (highest first), then in registration order. `MonologAdapter` pushes its own, the last pushed running first.
- `config/packages/monolog.yaml` (legacy kernel) only imports `config.new/packages/monolog.yaml`. Channels and handlers are declared once, in the new kernel's file. The processors of `config.new/services/monolog.php` are not wired in the legacy kernel: `Adaptation\Log` pushes its own.
- `Logger::create()` never breaks a request: it falls back to a `NullLogger` and reports through `error_log()`. `LoggingMiddleware` calls its logger unguarded.

## Overview

```mermaid
flowchart LR
    Bus["command.bus / query.bus"] --> LM["LoggingMiddleware"]
    LM --> EFP["ExceptionFormatterProcessor"]
    EFP --> H["Web, Route, Token, Uid processors"]
    H --> S["SanitizingProcessor"]
    S --> Fmt["LineFormatter (RFC3339)"]
    Fmt --> File["prod.web.log"]
    Req["HttpKernel ErrorListener"] --> ChR["channel request"] --> EFP
    App["$logger->error(..., ['exception' => $e])"] --> ChA["channel app"] --> EFP
```

## Bus middleware

Chain on `command.bus` ([`messenger.yaml`](../../../config.new/packages/messenger.yaml)): `validation → LoggingMiddleware → ThrowResultFailureMiddleware → DoctrineTransactionMiddleware → handler`. `query.bus` only has `validation → LoggingMiddleware → handler`: no transaction, and a failure carried by a result is not thrown. The transaction is owned by the bus ([ADR-0020](../adr/0020-apip-let-the-command-bus-own-the-transaction.md)); `LoggingMiddleware` sits outside it, so a handler exception is logged **after** the rollback, and a failure carried by a result **after** the commit: its writes are kept.

[`LoggingMiddleware`](../../../src/App/Shared/Infrastructure/Messenger/LoggingMiddleware.php) writes three records on the `app` channel per dispatch:

| Record                                          | Level                                                    | Context added                                             |
| ----------------------------------------------- | -------------------------------------------------------- | --------------------------------------------------------- |
| `Dispatching {bus_type} {handler_message}`      | `info`                                                   | `dispatch_id`, `bus_type`, `handler_message`, `payload`   |
| `Handled {bus_type} {handler_message}`          | `info`                                                   | `handlers`, `duration_ms`                                 |
| `Failed to handle {bus_type} {handler_message}` | `warning` (`\InvalidArgumentException`), else `critical` | `duration_ms`, `payload`, `exception` (already formatted) |

- `bus_type`: the bus name from `BusNameStamp` (`command.bus`), or `unknown`. `handler_message`: the message FQCN, named so to avoid a clash with Monolog's `message`.
- `dispatch_id`: `uniqid('', true)`, a correlator shared by the three records of one dispatch, not a secret.
- `payload`: built by [`LogPayloadNormalizer`](../../../src/App/Shared/Infrastructure/Logging/LogPayloadNormalizer.php), a bounded reflective walk that never calls getters, then sanitized by the middleware with the message class: denylisted keys and `#[Sensitive]` masked. On failure it falls back to `['__class' => …]` and logs a `warning`.
- On `command.bus`, [`ThrowResultFailureMiddleware`](../../../src/App/Shared/Infrastructure/Messenger/ThrowResultFailureMiddleware.php) throws the failure a `FailsAfterCommitResultInterface` carries once the transaction is committed ([ADR-0020](../adr/0020-apip-let-the-command-bus-own-the-transaction.md), amendment), after logging at `info` that the command failed after its handler returned; `LoggingMiddleware` then logs the failure as any other. A handler exception passes through it.
- A retryable database failure (`Doctrine\DBAL\Exception\RetryableException`: deadlock, lock wait timeout) from the handler or the commit is rolled back by `DoctrineTransactionMiddleware`, then replaced by `ConcurrentUpdateException` (a 409) with no previous exception. The original is logged at `error` (`web_finger_crossed` only flushes a request's buffer from `error` up), then `LoggingMiddleware` logs the `ConcurrentUpdateException` as a warning (`ExpectedFailureInterface`).
- A failing rollback never replaces the cause: when the server already ended the transaction, the rollback fails with "There is no active transaction"; that failure is logged at `debug` and absorbed. Nesting uses savepoints: an inner commit is only a savepoint that the outer transaction can still roll back.
- Blind spots: exceptions raised outside a dispatch (controllers, state providers, listeners, legacy) are logged by the `request` channel (`ErrorListener`) or by the caller, and reach the same processors. Fatal errors before kernel boot never reach Monolog.

## Processors

- [`ExceptionFormatter`](../../../src/App/Shared/Infrastructure/Logging/ExceptionFormatter.php) turns a `Throwable` into `{exceptions: [...]}`: a flat list, root first, each entry with the same six keys (`type`, `message`, `code`, `file`, `line`, `trace`). Caps are the class constants; past the chain cap, a final `@truncated` entry.
- `ExceptionFormatterProcessor` applies it to a raw `Throwable` under `context.exception`, on any channel. No-op when the key is already an array (bus records).
- `WebProcessor`, `RouteProcessor`, `TokenProcessor` fill `extra` with the request, route and user. Empty values in CLI.
- `UidProcessor` stamps `extra.uid`, one id per process, on every channel: the cross-file correlator.
- [`SanitizingProcessor`](../../../src/App/Shared/Infrastructure/Logging/SanitizingProcessor.php) applies `PayloadSanitizer` with no message class: keyword masking on `context`, `#[Sensitive]` not read; a `Stringable` is cast to text, only its URL secrets masked. On `extra`, only secrets in a URL query string, so the audit keys (`extra.token`) stay readable.

## Legacy bridge

Legacy and `src/Core` code cannot autowire Monolog. `Adaptation\Log\Logger::create($channel)` builds a [`MonologAdapter`](../../../src/Adaptation/Log/Adapter/MonologAdapter.php):

- One `StreamHandler` at `INFO`: `debug` dropped, no buffering (a `warning` is written at once, unlike the kernel's `fingers_crossed`).
- `LineFormatter` in RFC3339; no rotation (logrotate).

- Processors pushed: `UidProcessor` (one id shared by every channel logger of the process), `WebProcessor` from `$_SERVER`, `ExceptionFormatterProcessor`, `SanitizingProcessor`, plus `UpgradeRunIdProcessor` on the `upgrade` channel. Not `RouteProcessor` or `TokenProcessor`: they need Symfony services the legacy stack does not boot.
- The file name comes from the channel, through [`LogChannelInterface`](../../../src/Adaptation/Log/Channel/LogChannelInterface.php): `LogChannelEnum` gives `<env>.<slug>.log`; `ModuleLogChannel` gives a module's historical name, with no env prefix.
- `CentreonLog` and `CentreonUserLog` route their `TYPE_*` through `Adaptation\Log\Logger`. `pushLogFileHandler()` and `setPathLogFile()` are no-ops.
- `ExceptionLogger` still pre-formats with the legacy `ExceptionLogFormatter`: its records keep the legacy `context.exception` shape.
- `LoggerTrait` has no `@deprecated` tag on purpose: `DebugClassLoader` would cascade the deprecation onto every class using it.
