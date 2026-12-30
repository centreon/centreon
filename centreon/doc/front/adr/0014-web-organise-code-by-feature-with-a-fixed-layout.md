# ADR-0014: Organise `www/front_src` code by feature, with a fixed layout

- **Status:** Accepted
- **Date:** 2026-11-25
- **Scope:** Web

## Context

A [feature](../glossary.md#feature) of `www/front_src/src` owns everything it needs: its API calls, its components, its hooks, its state and its labels. The recent configuration pages follow the same layout, with `Configuration/HostGroups` as the canonical one.

An earlier shared rule placed the models in `api/models.ts` and named the form hook `useInputs.ts`. The audit of [MON-208227](https://centreon.atlassian.net/browse/MON-208227) counted 76 feature-root `models.ts` against 3 `api/models.ts`, and the rule was dropped in [dotfiles#159](https://github.com/centreon/dotfiles/pull/159).

One alternative was weighed: **organise by kind (`components/`, `hooks/`, `api/`) across the application.** It lost: a change to one screen then touches every top-level folder, and nothing says which files belong together.

Settled in [#12098](https://github.com/centreon/centreon/pull/12098).

## Decision

**Organise code by feature, never by kind**, and give every feature the **same layout**, the one the [layer file](../../../www/front_src/ARCHITECTURE.md#feature) describes. **Shared code goes up one level only when two features use it**, and into `packages/ui` when it is not specific to Centreon Web.

## Consequences

- A reviewer finds a feature's endpoints, decoders, state and labels at the same place in every feature.
- The rule is enforced in review.

## When to Amend

- Features stop being the unit of the application, for instance if pages move to separate packages.
