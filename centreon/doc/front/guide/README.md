# Guides

A guide is the entry point to a cross-cutting topic of the frontend: data fetching, client state, styling, translation, testing. It explains how that part of the application works as a whole and flags the pitfalls. It complements the [ADRs](../adr/README.md), which fix the implementation decisions, and links to them.

The [frontend `ARCHITECTURE.md`](../../../www/front_src/ARCHITECTURE.md) points to the guides that concern it. An ADR points to the guides that apply it in its `Relates to` section.

## What a guide is not

- **Not a layer map.** The inside of `www/front_src` and `packages/` is described by the frontend `ARCHITECTURE.md`.
- **Not a decision.** A choice between alternatives is an ADR. A guide cites it.
- **Not a how-to-run.** Running, building or setting up a folder or a package is the job of the `README.md` next to the code.
- **Not a glossary.** Terms are defined in the [glossary](../glossary.md). A guide links to them.

## Write a guide

1. Create `<topic>.md` in this folder, in kebab case.
2. Link the guide from the frontend `ARCHITECTURE.md`, in the same pull request.
3. Add the guide to the `Relates to` section of each ADR it applies, in the same pull request.
4. Open a pull request.

## What is expected

- **One topic per guide.** It answers "how does this work across the application, and what goes wrong".
- **Rules first:** the constraints a developer must not break come first, separate from the recommendations.
- **Cite, never list:** cite an ADR in the sentence where its rule applies (`[ADR-0015](../adr/0015-….md)`). Never add a list of ADRs: the index is the only list.
- **Link, never copy:** point to a real file of the codebase rather than pasting its code. Keep a short snippet only when no file shows the pattern. Never copy a tool's configuration, an ADR or another guide.
- **Tools rule:** a rule a tool can check (Biome, TypeScript) lives in the tool's configuration. The guide names the tool, not the rule's details.
- **No history:** what the code was, or how it was migrated, belongs in git.
- **Short:** aim for fewer than 80 lines. A guide that grows splits by audience (writing code, maintaining a subsystem, operating it).
- **Language:** English, short sentences, present tense.

## Change a guide

- Fix wording, links or facts in place.
- When the guide starts or stops applying a record, update that ADR's `Relates to` section in the same pull request.
- When a cited record is replaced, cite the new record.
- When a guide is renamed or removed, update the frontend `ARCHITECTURE.md` and the ADRs that link to it.
