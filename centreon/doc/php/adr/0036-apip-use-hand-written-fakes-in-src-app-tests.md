# ADR-0036: Use hand-written fakes in `src/App` tests, and mocks only when a fake is impossible

- **Status:** Accepted
- **Date:** 2026-11-05
- **Scope:** APIP

## Context

A `src/App` test replaces a dependency, such as a repository, with a [test double](../glossary.md#test-double); [ADR-0018](0018-apip-unit-test-every-building-block.md) unit-tests handlers with fake repositories. Some tests use hand-written fakes kept in a `Double/` folder; others build mocks with PHPUnit's `createMock()`. Reviews accept both.

One alternative was weighed:

- **Mock with a framework instead of fakes.** It lost: a mock pins the calls made rather than the behaviour, and breaks on every refactor.

Settled in [#12302](https://github.com/centreon/centreon/pull/12302).

## Decision

**Replace a dependency with a hand-written fake** that implements its interface, not with a mock. Place the fake in the context's `Double/` folder, `tests/php/App/<BC>/Infrastructure/Double/`, in `tests/php/App/Shared/…/Double/` when several contexts use it, or in `tests/php/App/Double/` for a double of the kernel or the file system (`FakeKernel`, `TemporaryConfigDirectory`); a module uses the same layout in its own test folder.

**A hand-written spy is allowed where the call itself is the behaviour**, such as a message dispatched to a bus (`CommandBusSpy`, `EventBusSpy`).

**A mock is allowed only when a fake is impossible**, such as a dependency that the tested code type-hints as a concrete class, and the pull request justifies it.

## Consequences

- A test asserts the resulting state, not the calls made, and survives a refactor of the code under test.
- A fake is written once and shared by every test of its context.
- Existing tests that use mocks stay until they are touched.
- The rule is enforced in review.

## When to Amend

- A recurring case appears where a fake cannot replace the dependency.

## Relates to

- [testing.md — Doubles](../guide/testing.md#doubles)
