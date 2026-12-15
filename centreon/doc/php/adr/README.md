# PHP ADRs

Decisions taken by the PHP team on the backend architecture. The process — when to write an ADR, how to write and change one — is in [`doc/adr.md`](../../adr.md). This file gives what is specific to the PHP stack. The records are listed in the [index](index.md); the terms they use are defined in the [glossary](../glossary.md).

## Scopes

`APIP`, `Core` or `Legacy`, as defined in the [glossary](../glossary.md#scope). File prefix: `apip`, `core` or `legacy`. Index order within a topic: APIP, then Core, then Legacy.

## Tools

PHPStan, deptrac, Rector, PHP CS Fixer.

## Examples

| Answer                 | Example                                                                                                        |
| ---------------------- | -------------------------------------------------------------------------------------------------------------- |
| 1. The tool's config   | Enum names end with `Enum`                                                                                     |
| 2. Layer file or guide | One test file per tested class                                                                                 |
| 3. Layer file or guide | Modules are copied into `www/modules/` at build time                                                           |
| 4. An ADR              | The bus handles transactions, not the handlers                                                                 |
| Migration (question 4) | Replacing Doctrine DBAL, Symfony Messenger or `webmozart/assert`                                               |
| Title                  | `Let the command bus own the transaction`                                                                      |
| Relates to             | A section of a [guide](../guide/README.md), with its code examples                                             |
| Cross-references       | `[ADR-0012](0012-apip-change-aggregate-internals-through-the-root.md)`, `[glossary](../glossary.md#aggregate)` |

## Exceptions

- A record before ADR-0016 may list several scopes and may lack the `Settled in` line.
- A Core or Legacy record may also cite an APIP record or ADR-0010.
