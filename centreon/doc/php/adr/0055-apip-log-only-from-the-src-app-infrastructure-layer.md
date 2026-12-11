# ADR-0055: Log a `src/App` failure once, from the Infrastructure

- **Status:** Accepted
- **Date:** 2026-11-12
- **Scope:** APIP

## Context

`LoggingMiddleware` logs every `command.bus` and `query.bus` dispatch, its outcome and the exception of a failing handler. A failure that reaches the bus is therefore logged once, at the boundary, with its masked payload. Some handlers log on top of it: the same failure is logged twice, and the handler depends on a logger for a side effect that is not business logic.

Two alternatives were weighed:

- **Let a handler log the failure of a best-effort step it ignores.** It lost: an adapter method whose contract is best-effort can log the failure with the context the handler passes, and keeps the handler free of logging.
- **Let an adapter log every failure before it throws.** It lost: the adapter cannot tell whether its caller ignores the failure, so a failure that propagates is logged twice.

Settled in [#12302](https://github.com/centreon/centreon/pull/12302).

## Decision

**A failure is logged once, by the Infrastructure.** The Application, the Domain and the repositories carry no logging.

- **A failure that reaches the bus** is logged by `LoggingMiddleware`, including the failure of a command a handler dispatches and then ignores.
- **A fact only the handler knows**, such as a vault that may diverge from the database, travels in a dedicated exception that wraps the caught one as `previous` and names the business identifiers in its message. An exception listener gives it the HTTP status of the exception it wraps.
- **A step the handler runs best-effort** goes through a port method whose contract is best-effort: it never throws, and its adapter logs the failure with the context the handler passes. The handler catches nothing.
- **An event handler delivered after the commit** runs outside `LoggingMiddleware`: it lets no failure escape, except a dedicated exception whose HTTP status is mapped, which the HTTP kernel logs.

## Consequences

- A handler is built and tested without a logger.
- The no-logger rule is checked by `LoggerOnlyInInfrastructureRule` in `phpstan.new.neon`. The handlers and repositories that log today are in the baseline until they are touched.
- A port gains a best-effort method only where a handler ignores the failure, and its adapter gets a logger.
- No exception listener passes on the wrapped status yet: the first dedicated exception introduces it.

## When to Amend

- `LoggingMiddleware` stops logging handler failures.
- Support needs a business trace that only the Application layer can produce.

## Relates to

- [logging.md — Rules](../guide/logging.md#rules)
- [vault.md — Vault writes in command handlers](../guide/vault.md)
