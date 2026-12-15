# ADR-0019: Group classes per aggregate only in the Domain model and ApiPlatform layers

- **Status:** Accepted
- **Date:** 2026-10-28
- **Scope:** APIP

## Context

[ADR-0002](0002-apip-name-domain-folder-model.md) groups the Domain model per aggregate and read model. `Infrastructure/ApiPlatform/` had the same pressure: `Resource/` and `State/` held the resources, DTOs, providers, processors and transformers of every aggregate side by side. In other layers, such as `Infrastructure/Dbal` or `Domain/Repository`, the class name already names its aggregate (`DbalContactGroupRepository`).

Two alternatives were weighed:

- **Group every layer per aggregate.** It lost: it adds a folder level everywhere, while the class name already carries the aggregate in the other layers.
- **Keep every layer flat.** It lost for ApiPlatform: one resource brings several DTOs, a provider, processors and transformers whose names do not all carry the aggregate.

Settled in [#12302](https://github.com/centreon/centreon/pull/12302).

## Decision

Group classes per aggregate in exactly **two** layers:

- **the Domain model**, under `Domain/Model/<Agg>/`, as set by [ADR-0002](0002-apip-name-domain-folder-model.md);
- **the ApiPlatform layer**, under `Infrastructure/ApiPlatform/Resource/<Agg>/` (resources and their `*Input` / `*Output` DTOs) and `Infrastructure/ApiPlatform/State/<Agg>/` (their providers, processors, transformers, and the helpers only that aggregate's resources use). `<Agg>` is the aggregate the resource's path belongs to, even when the resource exposes a read model (`/configuration/hosts/_resolve` goes in `Host/`). A resource whose path belongs to no aggregate uses the name of the read model it exposes. Helpers shared across resources stay at the `State/` root; other `ApiPlatform/` folders stay flat.

**Every other layer stays flat**: `Domain/Repository`, `Domain/Security`, `Application/Command`, `Application/Query`, `Infrastructure/Dbal`, `Infrastructure/Security`… Do not add an aggregate subfolder there, and do not ask for one in review.

## Consequences

- A new aggregate-owned file directly in `ApiPlatform/Resource/` or `ApiPlatform/State/` is a violation, even when its neighbours are flat. Flat files placed before this decision move in a dedicated refactor.
- The `State/` transformers and the DTOs of [ADR-0008](0008-apip-one-resource-per-path.md) go in the `<Agg>/` subfolder.

## When to Amend

- A flat layer grows enough that finding a class in it costs more than the extra folders would.
- The ApiPlatform `Resource` / `State` split itself changes.
