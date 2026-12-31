# ADR-0002: Name the domain folder `Model`, not `Aggregate`

- **Status:** Accepted
- **Date:** 2026-10-14
- **Scope:** APIP

## Context

`Domain/Aggregate/` holds more than aggregates: the [value objects](../glossary.md#value-object) and enums they share, and [read models](../glossary.md#read-model) that have no identity, are never written and do not extend `AggregateRoot`. The folder name no longer describes its contents. A [model](../glossary.md#model) covers every kind of domain object: an aggregate is a model, a model is not always an aggregate.

Two alternatives were weighed:

- **Keep `Aggregate/` and treat a read model as an aggregate.** It lost: the name stays misleading and nothing tells a reader which classes are write-side.
- **Keep `Aggregate/` for write-side roots, add `Model/` for read models and `ValueObject/` for shared value objects.** It lost: a value object is a model like an aggregate or a read model, and one folder holds them all without multiplying folders.

## Decision

In every bounded context under `src/App/` and in the BAM module, **replace `Domain/Aggregate/` with `Domain/Model/`**. Put the value objects and enums shared across the domain at the root of `Model/`. **Group each aggregate, and each read model, in its own subfolder.**

```
Domain/Model/
├── StatusEnum.php           # enum shared by the Order aggregate and the Timeline read model
├── Amount.php               # value object shared across the domain
├── Order/
│   ├── Order.php            # aggregate root
│   ├── OrderId.php          # value object, identifies the root
│   └── OrderLine.php        # entity
└── Timeline/
    ├── Timeline.php         # read model
    └── TimelinePeriod.php   # value object, used by this read model only
```

The shared building blocks of `App/Shared/Domain/Aggregate/` (`AggregateRoot`, `AggregateRootId`, `TriStateEnum`, the `*ScopedInterface` interfaces) move to `App/Shared/Domain/Model/`.

## Consequences

- The folder name matches its contents. Whether a class is an aggregate shows in the code (it extends `AggregateRoot`), not in its path: read and write are not physically separated.
- Moving a context changes namespaces, imports and deptrac layers: it is a dedicated refactor, one bounded context at a time, never inside a feature change. A new bounded context uses `Model/` from the start.
- Until its refactor, a context keeps `Domain/Aggregate/` and new classes go there. `MonitoringConfiguration` already holds both folders.
- A value object used by a single aggregate stays in that aggregate's subfolder. It moves to the root of `Model/` once a second subfolder needs it.

## When to Amend

- Read models need behaviour or dependencies the domain should not carry: they move to dedicated read models in the infrastructure layer.
- The mix of read and write classes in `Model/` causes a write-side rule to be applied to a read model, or the reverse.
