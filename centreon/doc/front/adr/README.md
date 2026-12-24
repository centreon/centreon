# Frontend ADRs

Decisions taken by the frontend team on the React code. The process — when to write an ADR, how to write and change one — is in [`doc/adr.md`](../../adr.md). This file gives what is specific to the frontend stack. The records are listed in the [index](index.md); the terms they use are defined in the [glossary](../glossary.md).

## Scopes

`Web` or `UI`, as defined in the [glossary](../glossary.md#scope). File prefix: `web` or `ui`. Index order within a topic: Web, then UI.

## Tools

Biome, TypeScript.

## Examples

| Answer                 | Example                                                                                                                |
| ---------------------- | ---------------------------------------------------------------------------------------------------------------------- |
| 1. The tool's config   | Formatting and import order                                                                                            |
| 2. Layer file or guide | Mock responses of a browser test go in the feature's `utils.ts`                                                        |
| 3. Layer file or guide | Shared packages are consumed through the pnpm workspace                                                                |
| 4. An ADR              | Keep client state in Jotai atoms                                                                                       |
| Migration (question 4) | Tailwind over CSS-in-JS, Jotai over another store, or Ramda and dayjs                                                  |
| Title                  | `Decode every API response with a JsonDecoder`                                                                         |
| Relates to             | A [guide](../guide/README.md) section, or [`MIGRATING_FROM_CYPRESS.md`](../../../test-setup/MIGRATING_FROM_CYPRESS.md) |
| Cross-references       | `[ADR-0015](0015-web-fetch-through-use-fetch-query-and-use-mutation-query.md)`, `[glossary](../glossary.md#feature)`   |
