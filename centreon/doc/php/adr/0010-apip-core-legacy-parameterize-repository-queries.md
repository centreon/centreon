# ADR-0010: Build repository SQL with the `QueryBuilder` and bound parameters, never string concatenation

- **Status:** Accepted
- **Date:** 2026-06-17
- **Scope:** APIP/Core/Legacy

## Context

A [review comment on PR 8803](https://github.com/centreon/centreon/pull/8803/changes#r3378773489) found SQL built by concatenating request data. The same pattern existed in every `filterByCriteria` in `src/App`. [PR 10789](https://github.com/centreon/centreon/pull/10789) fixed the existing code.

## Decision

Build repository queries with the **`QueryBuilder`** rather than raw SQL strings. Only a statement the builder in use cannot express is written as a literal SQL string, its values still bound: an upsert or a recursive CTE with the Doctrine DBAL `QueryBuilder`, and also a `UNION` or any CTE with the `ConnectionInterface` one. Pass every value as a **bound query parameter**: `setParameter()` or `createNamedParameter()` on the `QueryBuilder`, or `QueryParameters` where a query goes through `ConnectionInterface`. **Never** concatenate or interpolate request data into SQL, including `LIKE` patterns and dynamic filters. Take an identifier (column, sort order, table) from an allowlist, never from the input, and escape `%`, `_` and `\` in a value bound to a `LIKE`, since `\` is the default escape character of MySQL and MariaDB.

## Consequences

- The existing `filterByCriteria` implementations were fixed in [PR 10789](https://github.com/centreon/centreon/pull/10789).
- Review checks the rule. A search for concatenated SQL is only a heuristic, so a hit is confirmed by reading the code.

## When to Amend

- No foreseeable trigger. Revisit only if a concrete problem surfaces.

## Relates to

- [database.md — Database access outside src/App](../guide/database.md)
