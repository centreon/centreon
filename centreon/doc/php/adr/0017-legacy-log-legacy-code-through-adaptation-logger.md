# ADR-0017: Log from legacy code only through the `Adaptation\Log` loggers

- **Status:** Accepted
- **Date:** 2026-10-28
- **Scope:** Legacy

## Context

Legacy code offers several logging entry points: `CentreonLog`, `CentreonUserLog`, `error_log()`, the `Centreon\Domain\Log\*` classes and `ExceptionLogger`. Their lines land in different files with different shapes. `CentreonLog` is deprecated and already reroutes through `Adaptation\Log`, which builds a Monolog logger aligned with `config.new/packages/monolog.yaml`: same channels, same files, same format, same masking and exception formatting as `src/App` ([logging-pipeline.md](../guide/logging-pipeline.md#legacy-bridge)).

Two alternatives were weighed:

- **Keep `CentreonLog`, since it already reroutes through `Adaptation\Log`.** It lost: it is deprecated, maps its identifiers onto a fixed subset of channels, and offers no module channel.
- **Inject a PSR-3 logger, as `src/App` does.** It lost: much legacy code (`www/` scripts and functions) is not built by the Symfony container, and where it is, the autowired logger has no masking and no exception formatting.

Settled in [#12302](https://github.com/centreon/centreon/pull/12302).

## Decision

**Log every line written or touched in the [Legacy scope](../glossary.md#scope) through an `Adaptation\Log` logger**, obtained from its static factory where the line is written: `Logger::create()` with a `LogChannelEnum` channel or a `ModuleLogChannel`, or a dedicated logger (`LoggerAuthentication`, `LoggerPassword`, `LoggerToken`, `LoggerUpgrade`). The rule applies to legacy call sites, not to the `Adaptation` layer's internals.

## Consequences

- Legacy and `src/App` lines land in the same files, with the same shape and the same masking.
- The alignment is kept by hand: a channel used outside `src/App` must also be added to `LogChannelEnum`. Handlers and levels still differ on some channels ([logging-pipeline.md](../guide/logging-pipeline.md#legacy-bridge)).
- The deprecated entry points are not removed: existing calls stay until their line is touched. The rule is enforced in review.

## When to Amend

- No legacy code remains.
- The `Adaptation` layer's logging is replaced, or it reads `monolog.yaml` itself instead of being aligned with it.

## Relates to

- [logging.md — Rules](../guide/logging.md#rules)
- [logging-pipeline.md — Legacy bridge](../guide/logging-pipeline.md#legacy-bridge)
