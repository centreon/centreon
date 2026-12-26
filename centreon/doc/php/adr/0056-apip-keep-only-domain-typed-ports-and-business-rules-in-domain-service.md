# ADR-0056: Keep only domain-typed ports and pure business rules in `Domain/Service`

- **Status:** Accepted
- **Date:** 2026-11-15
- **Scope:** APIP

## Context

A `src/App` context has two `Service/` folders, and nothing said what goes where. `Domain/Service` mixed [ports](../glossary.md#port) that take Domain value objects (`DnsResolver`), ports that take none (`GorgoneNodesSynchronizer::synchronize(): void`) and pure business rules (`HostAddressResolver`). The review of [PR 12170](https://github.com/centreon/centreon/pull/12170) raised it when every port of the `Upgrade` context, technical ones included (locks, cache, logging), moved to `Domain/Service`.

Two alternatives were weighed:

- **Every port other than a repository in `Domain/Service`.** It lost: the Domain would declare technical capabilities it never uses, logging included, against [ADR-0055](0055-apip-log-only-from-the-src-app-infrastructure-layer.md).
- **Every port in the layer that calls it.** It lost: Domain ports such as `ServiceDeployer` are only called by handlers, yet belong to the language of the Domain, as repositories do.

Settled in [#12302](https://github.com/centreon/centreon/pull/12302).

## Decision

- **`Domain/Service/` holds** the ports of the context, other than repositories, **whose signatures take or return a Domain type**, and **stateless business rules**: concrete classes that depend only on the Domain.
- **A port whose signatures use no Domain type** (a lock, a cache, a file to write) is a technical capability: it lives in **`Application/`**, next to the handlers that call it.
- **`Application/Service/` holds only concrete classes** shared by several handlers of the context. No interface goes there.

## Consequences

- Whether a port belongs to the Domain is read from its signatures: `PortsInServiceFoldersRule` in `phpstan.new.neon` checks both port placements. `GorgoneNodesSynchronizer` is in the baseline until a dedicated refactor moves it.
- The Domain never declares a logging port, nor a lock or cache port whose signatures carry no Domain type.
- That a concrete class of `Domain/Service` is a stateless business rule is enforced in review; deptrac keeps its dependencies in the Domain.

## When to Amend

- A context needs a technical port that the Domain itself calls.
