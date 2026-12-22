# ADR-0021: Enforce invariants with `webmozart/assert`, not hand-rolled assertions and custom exceptions

- **Status:** Accepted
- **Date:** 2026-10-28
- **Scope:** APIP

## Context

Value objects enforce their invariants in the constructor; entities and aggregates in the constructor and in every business method that changes their state. Application code checks preconditions before acting. The project depends on `webmozart/assert`, whose `Assert::*` throws `Webmozart\Assert\InvalidArgumentException`, a subclass of the native `\InvalidArgumentException`. The temptation is to re-invent assertions with a bespoke validator and its own exception, as the legacy stack did with `Centreon\Domain\Common\Assertion\Assertion`: each invariant then has its own vocabulary, and every layer that maps a rejection must know them all.

Two alternatives were weighed:

- **Keep the legacy `Assertion` class.** It lost: it is a legacy type the domain must never see, and it duplicates webmozart.
- **Write Centreon's own assertions, with no library in the domain.** It lost: it rewrites a maintained library for no gain in behaviour.

Settled in [#12302](https://github.com/centreon/centreon/pull/12302).

## Decision

In `src/App`, enforce invariants and preconditions with **`Webmozart\Assert\Assert`**, the one webmozart class deptrac's `Helpers` layer lets the domain use. When webmozart lacks a reusable, Centreon-specific check, add it to **`App\Shared\Domain\Assert\Assert`**, delegating to webmozart so it throws the same exception.

Do **not** write a parallel assertion helper, and do **not** raise a custom exception, for a check webmozart already provides. Native `\assert()` can be disabled in production: use it only to narrow a type the code already guarantees, never to check a value.

A domain exception that expresses a business outcome rather than a malformed value (`AggregateNotFoundException`, `AggregateConflictException`, `AccessDeniedException`) is unaffected.

## Consequences

- Invariants read the same everywhere, and every rejection reaches the boundary as a native `\InvalidArgumentException`, the type code catches: `deptrac_hexa.yaml` keeps `Webmozart\Assert\InvalidArgumentException` and the legacy `Assertion` out of the domain and the application.
- A new reusable check adds a method to the shared `Assert`; a one-off check stays an inline `Assert::*` call.
- An `Assert::*` message can carry the rejected value: see [logging.md — Rules](../guide/logging.md#rules) before asserting on a secret.
- How a rejection becomes an HTTP response, and where a write request is validated, is set by [ADR-0001](0001-apip-validate-in-input-and-handler.md).

## When to Amend

- `webmozart/assert` is dropped or replaced as the assertion library.
- The domain must become free of external dependencies.

## Relates to

- [logging.md — Rules](../guide/logging.md#rules)
