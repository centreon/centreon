# ADR-0004: Implement Transformers as dedicated classes behind `TransformerInterface`

- **Status:** Accepted
- **Date:** 2026-09-03
- **Scope:** APIP

## Context

A Dbal Transformer hydrates domain objects from the array returned by the database. It acts as a private class of its repository, and would disappear if an ORM were used. Should it just be a private method of the repository, and is `TransformerInterface` worth keeping?

Two alternatives were weighed:

- **Make the Transformer a private method of the repository.** It lost: a Transformer can then neither be reused by other Transformers nor be unit-tested on its own.
- **Rename the pattern to Hydrator or Mapper.** It lost: a Transformer covers more than hydration, it also converts between a resource and a domain object.
- **Let a Transformer fetch what it maps through a port, never a connection.** It lost: a port still hides the I/O from the caller, which cannot batch it, and the test still needs a fake. Settled in [#12663](https://github.com/centreon/centreon/pull/12663).

## Decision

Implement each Transformer as a **dedicated class**, never as a private repository method, behind **`TransformerInterface`** and its single `transform()` entry point. Keep the name **Transformer**.

A Transformer **does no I/O**: its constructor injects no connection, repository, **port**, bus or client. What a mapping needs is fetched before it and passed as input.

## Consequences

- A Transformer can depend on other Transformers to build a full object graph, and is unit-tested on its own.
- `TransformerImplementsInterfaceRule` and `TransformerWithoutIoRule` in `phpstan.new.neon` check that a `*Transformer` implements the interface and injects no connection, repository, bus or client. The Transformers that fetch today are in the baseline until they are touched. A port is enforced in review only.
- A Transformer that needs a `reverse()` implements a second interface, `ReverserInterface`; no Transformer is required to. Introducing it is tracked in [MON-213356](https://centreon.atlassian.net/browse/MON-213356).

## When to Amend

- An ORM replaces the hand-written Dbal hydration.
