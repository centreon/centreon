# Documentation

How the repository documents itself: an agent or a developer finds each piece of information in one place, by one path, and loads only the layer it works on.

## The pieces

| Piece                | Where                                                                                                                           | Holds                                                                                                       | Reached                                             |
| -------------------- | ------------------------------------------------------------------------------------------------------------------------------- | ----------------------------------------------------------------------------------------------------------- | --------------------------------------------------- |
| Entry point (agents) | [`AGENTS.md`](../AGENTS.md); `CLAUDE.md` imports it                                                                             | What the repository is, priority of instructions, branch and commit conventions, where docs live            | Every session started in `centreon/`                |
| Entry point (humans) | [root `README.md`](../../README.md) → org [`CONTRIBUTING.md`](https://github.com/centreon/.github/blob/master/CONTRIBUTING.md)  | Links only                                                                                                  | —                                                   |
| Map                  | [`ARCHITECTURE.md`](../ARCHITECTURE.md)                                                                                         | Zones, kernels, test locations, rules shared by several zones; the only map from a folder to its layer file | Linked from `AGENTS.md`                             |
| Layer files          | `ARCHITECTURE.md` in `src/App/`, `src/Core/`, `www/`, `www/front_src/`                                                          | The layer's structure, request flow, tests, checks, strong rules; the ADRs and guides that apply            | Through the layer's routing rule                    |
| Routing rules        | [`.claude/rules/`](../.claude/rules/)                                                                                           | One zone's `paths:` globs and one sentence linking one repository file                                      | Automatically, when a matching file is read         |
| Guides               | [`php/guide/`](php/guide/README.md), [`front/guide/`](front/guide/README.md), this file                                         | One cross-cutting topic: rules, then pitfalls                                                               | Linked from layer files; this file from `AGENTS.md` |
| ADRs                 | [`php/adr/`](php/adr/index.md), [`front/adr/`](front/adr/index.md)                                                              | Debated structural decisions and their reason                                                               | Through the index and layer files                   |
| Doc-type processes   | [`adr.md`](adr.md), [`guides.md`](guides.md); a `README.md` per stack in `php/adr/`, `front/adr/`, `php/guide/`, `front/guide/` | How to write and change an ADR or a guide; the README gives the stack's scopes, tools and examples          | From the ADR index and the stack README             |
| Glossaries           | [`php/glossary.md`](php/glossary.md), [`front/glossary.md`](front/glossary.md)                                                  | Team definitions                                                                                            | Linked from `AGENTS.md`                             |
| READMEs              | Next to the code                                                                                                                | How to run, build or use that folder                                                                        | When working in the folder                          |
| Tool configs         | PHPStan, deptrac, Rector, PHP CS Fixer, Biome, TypeScript                                                                       | Every rule a tool checks                                                                                    | Enforced, not read                                  |

## Where a piece of information goes

Ask in this order. The first match gives the information its home.

1. **A tool can check it** → the tool's config. Not checked → one line in the layer file or guide, marked "not yet enforced by a tool" when a tool rule is planned, "enforced in review only" otherwise.
2. **A structural decision the team debated between real alternatives** → an ADR. Full test: [When to write an ADR](adr.md#when-to-write-an-adr).
3. **A fact, a consequence of the layer's architecture, or an undebated convention** → one line in the layer's `ARCHITECTURE.md`.
4. **How a cross-cutting topic works and what goes wrong** → a guide.
5. **How to run, build or set up a folder** → its README.
6. **A term** → the glossary.

`.claude/` holds routing rules only: the repository stays complete without it.

## Hard rules

- One place per piece of information. Everything else links to it, never copies it.
- A routing rule holds only its globs and one linking sentence. **No `@` import**: an import in a path-scoped rule loads at session start, whatever the globs.
- One routing rule per zone. Zones do not overlap.
- The map is the only list from a folder to its layer file.
- The ADR index is the only list of ADRs. Guides cite ADRs in their text, never list them. ADRs link back through `Relates to`.
- A README next to the code holds no code rule and no architecture.
- A doc-type README holds how to write that kind of doc, nothing about the code.
- On conflict, the [priority of instructions](../AGENTS.md#priority-of-instructions) decides.

## Writing style

- Layer files: terse factual fragments, no prose, no time words ("today", "for now"). Point to the config that enforces a rule.
- Guides: see [What is expected](guides.md#what-is-expected).
- ADRs: see [What is expected](adr.md#what-is-expected).
- Everywhere: English, short sentences, present tense.

## How to check a change

- Run a fresh headless session from `centreon/`, project settings only: `claude -p "<prompt>" --setting-sources project --strict-mcp-config --no-chrome --output-format json`.
- Read its transcript (`~/.claude/projects/<cwd>/<session>.jsonl`): an `instructions` attachment is loaded at start, a `nested_memory` attachment is loaded on a file read, tool calls are the files the agent opened.
- Run it on a clean tree: the session context includes `git status`, and an agent opens modified rules itself, which hides automatic loading.
- Check that every relative link resolves.

## Adding something new

| You add                      | Also update                                                                                |
| ---------------------------- | ------------------------------------------------------------------------------------------ |
| A layer                      | Its `ARCHITECTURE.md`, a routing rule, a row in the map                                    |
| A guide                      | See [Write a guide](guides.md#write-a-guide)                                               |
| An ADR                       | See [Write an ADR](adr.md#write-an-adr)                                                    |
| A tool rule replacing an ADR | See [Change an ADR](adr.md#change-an-adr); remove any "not yet enforced" line              |
| A README                     | Nothing to copy from it. Link it from the map or the root README when it is an entry point |
