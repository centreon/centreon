# ADR-0070: Authorize every `src/App` write operation through a voter declared on the operation

- **Status:** Accepted
- **Date:** 2026-11-16
- **Scope:** APIP

## Context

An operation that declares no authorization is open to every authenticated user. `src/App` write operations declare it on the ApiPlatform operation, with a permission enum value that a voter decides, and their handlers check no permission. No record said so.

Two alternatives were weighed:

- **Check the permission in the handler.** It lost: the handler would depend on the security layer, and a forgotten check would still leave the operation open.
- **Check it in the provider or the processor.** It lost: the check is invisible on the resource, where a reviewer reads the operation.

Settled in [#12663](https://github.com/centreon/centreon/pull/12663).

## Decision

**Every write operation** (`Post`, `Put`, `Patch`, `Delete`) **declares its authorization on the operation**: `security:`, or `securityPostValidation:` when the decision needs the deserialized object, calling `is_granted()` with a permission enum value.

**A voter of the context's `Infrastructure/Security/` decides it.** A handler checks no permission. A provider or a processor that decides per item asks the same voter.

Which resources a user may see or change is the access scope of [ADR-0015](0015-apip-scope-resource-access-with-acting-user-and-access-scope.md), not a permission.

## Consequences

- The authorization of an operation is read on the resource.
- A read operation declares one too, unless it is open to every authenticated user, which its pull request states.
- The rule is enforced in review.

## When to Amend

- Authorization moves out of ApiPlatform, such as to a messenger middleware for commands dispatched outside HTTP.

## Relates to

- [permissions.md — Permissions — src/App](../guide/permissions.md)
