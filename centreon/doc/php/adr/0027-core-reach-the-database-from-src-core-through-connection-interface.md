# ADR-0027: Reach the database from `src/Core` only through `ConnectionInterface` and its builders

- **Status:** Accepted
- **Date:** 2026-11-05
- **Scope:** Core

## Context

`src/Core` repositories reach the database in two ways. The older ones extend `AbstractRepositoryRDB` or `AbstractRepositoryDRB` and use the raw `prepare()`/`bindValue()`/`fetch*()` idiom of `\PDO`. The newer ones extend `DatabaseRepository`, which came with the DBAL connection in [#5990](https://github.com/centreon/centreon/pull/5990) and injects an `Adaptation\Database\Connection\ConnectionInterface`. `CentreonDB` and `DatabaseConnection` implement that interface too, but they also extend `\PDO`, so they invite the idiom `ConnectionInterface` was built to replace. `ConnectionInterface` provides query and expression builders, typed parameters and fetch and write methods that take both.

Two alternatives were weighed:

- **Keep the `\PDO` methods, with prepared statements.** It lost: the statement idiom is verbose and untyped, and it leaves `\PDO` in new code with no path out.
- **Inject Doctrine DBAL's `Connection`, as `src/App` does.** It lost for `src/Core`: `ConnectionInterface` is the one connection type that `DatabaseRepository`, `CentreonDB` and `DatabaseConnection` already share, so new and existing code keep a single way to reach the database.

Settled in [#12302](https://github.com/centreon/centreon/pull/12302).

## Decision

In any new repository, method or class of `src/Core`, **type the connection as `ConnectionInterface`**, **build the query with its builders** and **pass every value as a typed `QueryParameter`**.

**Never** call the `\PDO` methods or the deprecated `CentreonDB` methods, `getNativeConnection()`, `quoteString()` or `createMultipleBindQuery()`, which binds through `\PDO`.

## Consequences

- The `\PDO` surface stays out of new code, and every value reaches the database as a typed, bound parameter.
- The `ConnectionInterface` query builder has no `UNION`, CTE or upsert: those statements are written as literal SQL, their values still bound.
- A query written against `ConnectionInterface` is rewritten with Doctrine DBAL when its class moves to `src/App`.
- The rule is blocking on new code but forces no rewrite of existing code. It is enforced in review: a search for `prepare(` or `createMultipleBindQuery(` is only a heuristic.

## When to Amend

- `src/Core` is fully migrated to `src/App`.
- The `Adaptation` layer's database interfaces are replaced.

## Relates to

- [database.md — 1. Core repository](../guide/database.md#1-core-repository)
- [database.md — 4. Transactions](../guide/database.md#4-transactions)
