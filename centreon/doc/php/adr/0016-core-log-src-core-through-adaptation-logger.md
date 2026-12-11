# ADR-0016: Log from `src/Core` only through the `Adaptation\Log` loggers

- **Status:** Accepted
- **Date:** 2026-11-05
- **Scope:** Core

## Context

`src/Core` logs mostly through `Centreon\Domain\Log\LoggerTrait`, and a few classes through an injected `LoggerInterface`, `ExceptionLogger`, `CentreonLog` or `CentreonUserLog`. Their lines land in different files with different shapes. `Adaptation\Log` builds a Monolog logger aligned with `config.new/packages/monolog.yaml`: same channels, same files, same format, same masking and exception formatting as `src/App` ([logging-pipeline.md](../guide/logging-pipeline.md#legacy-bridge)).

Two alternatives were weighed:

- **Keep `LoggerTrait`.** It lost: it is a second entry point beside `Adaptation\Log`, configured in the container apart from it.
- **Inject a `LoggerInterface` built by the container.** It lost: the autowired logger of the `config/` kernel has no masking, no exception formatting and no module channels, and wiring an `Adaptation\Log` logger instead needs container configuration that most `src/Core` contexts do not have.

Settled in [#12302](https://github.com/centreon/centreon/pull/12302).

## Decision

**Log every line written or touched in `src/Core` through an `Adaptation\Log` logger**, obtained from its static factory where the line is written: `Logger::create()` with a `LogChannelEnum` channel or a `ModuleLogChannel`, or a dedicated logger (`LoggerAuthentication`, `LoggerPassword`, `LoggerToken`, `LoggerUpgrade`).

## Consequences

- `src/Core` and `src/App` lines land in the same files, with the same shape and the same masking.
- The alignment is kept by hand: a channel used outside `src/App` must also be added to `LogChannelEnum`. Handlers and levels still differ on some channels ([logging-pipeline.md](../guide/logging-pipeline.md#legacy-bridge)).
- No container configuration is needed, but a `Logger::create()` call cannot be replaced by a fake: a test swaps a dedicated logger's instance by reflection.
- Existing calls through the other entry points stay until their line is touched. The rule is enforced in review.

## When to Amend

- `src/Core` is fully migrated to `src/App`.
- The `Adaptation` layer's logging is replaced, or it reads `monolog.yaml` itself instead of being aligned with it.

## Relates to

- [logging.md — Rules](../guide/logging.md#rules)
- [logging-pipeline.md — Legacy bridge](../guide/logging-pipeline.md#legacy-bridge)
