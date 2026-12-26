# ADR-0071: Read the current time in `src/App` from an injected `ClockInterface`

- **Status:** Accepted
- **Date:** 2026-11-16
- **Scope:** APIP

## Context

Code that reads the current time itself (`new \DateTimeImmutable()`, `time()`) cannot be tested at a boundary: a test cannot fix that time, so it asserts around it or not at all. Symfony registers a `clock` service, autowirable as `Psr\Clock\ClockInterface`, and `symfony/clock` provides `MockClock` for tests.

Two alternatives were weighed:

- **The static `Symfony\Component\Clock\Clock::get()`.** It lost: the Domain may not depend on Symfony, and a static call hides the dependency.
- **Keep reading the time directly, and compare with a margin in tests.** It lost: an expiry or an ordering at the boundary cannot be tested.

Settled in [#12663](https://github.com/centreon/centreon/pull/12663).

## Decision

**Read the current time from an injected `Psr\Clock\ClockInterface`.**

**An aggregate or a value object receives the current time as a parameter** from its caller (`$token->isExpired($now)`); a Domain service may inject `ClockInterface`. A handler passes `$this->clock->now()` to the event it fires instead of relying on a `firedAt` default.

**A test fixes the time** with `Symfony\Component\Clock\MockClock`.

## Consequences

- Time-dependent behaviour is tested at its boundary.
- `CurrentTimeFromClockRule` (`phpstan.new.neon`) reports `new \DateTime(Immutable)()` / `('now')`, `time()` and `date()` without a timestamp in `src/App`. The existing reads, such as the `firedAt` defaults of the events, are in the baseline until they are touched.
- `symfony/clock` is installed as a dependency of another package; the first pull request that uses it directly adds it to `composer.json`.

## When to Amend

- The PSR clock is replaced, or the Domain is allowed a static time source.
