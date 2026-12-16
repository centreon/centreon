# ADR-0028: Reach the database from legacy code only through `ConnectionInterface` and its builders

- **Status:** Accepted
- **Date:** 2026-11-05
- **Scope:** Legacy

## Context

Legacy code reaches the database through `CentreonDB` (`$pearDB`, or `new CentreonDB('centstorage')` for the real-time database), `DatabaseConnection`, or a repository extending `AbstractRepositoryDRB` or `AbstractRepositoryRDB`, with the raw `prepare()`/`bindValue()`/`fetch*()` idiom of `\PDO`. `CentreonDB` and `DatabaseConnection` implement `Adaptation\Database\Connection\ConnectionInterface`, but they also extend `\PDO`, so they invite the idiom `ConnectionInterface` was built to replace. `ConnectionInterface` provides query and expression builders, typed parameters and fetch and write methods that take both.

Two alternatives were weighed:

- **Keep `CentreonDB` and its `\PDO` methods, with prepared statements.** It lost: the statement idiom is verbose and untyped, and it leaves `\PDO` in new code with no path out.
- **Inject Doctrine DBAL's `Connection`, as `src/App` does.** It lost for legacy: much legacy code is not built by the Symfony container, and `ConnectionInterface` is what the existing connections already provide, so legacy code gets it without a new dependency.

Settled in [#12302](https://github.com/centreon/centreon/pull/12302).

## Decision

In any new function, class or method in the [Legacy scope](../glossary.md#scope), **type the connection as `ConnectionInterface`** (an existing `CentreonDB` implements it), **build the query with its builders** and **pass every value as a typed `QueryParameter`**.

**Never** call the `\PDO` methods or the deprecated `CentreonDB` methods, `getNativeConnection()`, `quoteString()` or a `createMultipleBindQuery()` (the trait's, the `sqlCommonFunction.php` one, or the private copies of `CentreonDowntime` and `CentreonServicegroups`), which bind through `\PDO`.

## Consequences

- The `\PDO` surface stays out of new code, and every value reaches the database as a typed, bound parameter.
- A new method of an existing class keeps the class's structure: its existing connection, such as `$this->db`, already implements `ConnectionInterface`.
- The `ConnectionInterface` query builder has no `UNION`, CTE or upsert: those statements are written as literal SQL, their values still bound.
- The rule is blocking on new code but forces no rewrite of existing code. It is enforced in review: a search for `CentreonDB`, `prepare(` or `createMultipleBindQuery(` is only a heuristic.

## When to Amend

- No legacy code remains.
- The `Adaptation` layer's database interfaces are replaced.

## Relates to

- [database.md — 2. Legacy code](../guide/database.md#2-legacy-code)
- [database.md — 4. Transactions](../guide/database.md#4-transactions)
