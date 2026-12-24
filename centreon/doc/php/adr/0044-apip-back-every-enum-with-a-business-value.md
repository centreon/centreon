# ADR-0044: Back every new `src/App` enum with a business value, a string by default

- **Status:** Accepted
- **Date:** 2026-11-06
- **Scope:** APIP

## Context

Most `src/App` enums are string-backed, but nothing says an enum must be backed, and the exceptions get copied. A pure enum exposed by the API needs a hand-written resolver and its test (`ServiceNotificationOptionEnumResolver`, copied into `ServiceStalkingOptionEnumResolver`). An enum backed by storage codes (`CommandTypeEnum`, `1` to `4`) needs a hand-written `fromName()` and list of names for the API. A string-backed enum needs none of that: API Platform and the Symfony serializer read, write and validate it by its value, and list its cases in the OpenAPI doc.

Two alternatives were weighed:

- **Keep pure enums, and map them in the infrastructure.** It lost: every pure enum exposed by the API needs its own resolver and test, and the mapping can drift from the cases it lists.
- **Back with a storage value** (`1` to `4`, `'d'`, `'1'`). It lost: the storage format of a table leaks into the Domain and the API contract.

Settled in [#12302](https://github.com/centreon/centreon/pull/12302).

## Decision

**Every new `src/App` enum is backed.**

**The backing value is a stable business value, exposed as is when the API exposes it: a `string` by default** (`case UseDefault = 'use_default';`), **an `int` when the business value is a number**, such as a priority (`case High = 3;`). A storage code is never a backing value, whatever its type.

**Any other representation is mapped in the Infrastructure, never in the enum**: a storage format (the engine letters, a numeric column) in the Dbal layer, and an API value that already differs from the backing value in an ApiPlatform transformer, so that backing an existing enum never breaks the API contract.

## Consequences

- API Platform reads and writes an enum without a resolver, and its cases appear in the generated API doc.
- The backing value of a case exposed by the API is part of its contract: renaming it is a breaking change, unless an ApiPlatform transformer keeps the old value.
- Backing an existing enum is a change of its own, as [#12522](https://github.com/centreon/centreon/pull/12522) did for `NotificationOptionEnum`. `EnumIsBackedRule` checks that an enum is backed; it is not registered until the remaining pure enums are backed ([MON-214471](https://centreon.atlassian.net/browse/MON-214471)).
- The choice of the backing value is enforced in review.

## When to Amend

- API Platform stops (de)serializing backed enums by their value.
