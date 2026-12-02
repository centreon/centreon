# Architecture Decision Records

An ADR records one decision taken by the frontend team on the React code: the context, the decision, its consequences and the facts that would reopen it. The existing records are listed in the [index](index.md), the only list of ADRs. The terms they use are defined in the [glossary](../glossary.md).

## When to write an ADR

An ADR keeps the memory of an architecture decision: there were alternatives, and the reason for the choice must outlive the discussion. Not every strong rule needs one.

**Architecture**, for an ADR, is a choice about the structure of the code — where things live, what may depend on what, which mechanism owns a cross-cutting concern (data fetching, client state, styling, translation) — that the team debated between real alternatives.

Ask these questions in order. The first answer that does not say "next question" gives the rule its home.

| #   | Question                                                                                                       | Yes                                                   | No                                                                                                                                                 |
| --- | -------------------------------------------------------------------------------------------------------------- | ----------------------------------------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------- |
| 1   | **Tool:** can a tool check it (Biome, TypeScript)?                                                             | The tool's config _(ex: Formatting and import order)_ | Next question                                                                                                                                      |
| 2   | **Structure:** does it decide where code lives, what may depend on what, or which mechanism owns a concern?    | Next question                                         | One line in the layer's `ARCHITECTURE.md` or a [guide](../guide/README.md) _(ex: Mock responses of a browser test go in the feature's `utils.ts`)_ |
| 3   | **Alternatives:** did the team weigh at least one real alternative, with its consequences?                     | Next question                                         | The layer's `ARCHITECTURE.md` or a guide _(ex: Shared packages are consumed through the pnpm workspace)_                                           |
| 4   | **Weight:** does it set a dependency rule, would replacing it be a migration, or was the debate worth keeping? | **An ADR** _(ex: Keep client state in Jotai atoms)_   | One line in the layer's `ARCHITECTURE.md` or a guide                                                                                               |

- **Layer file or guide:** a fact or convention of one layer goes in that layer's `ARCHITECTURE.md`. How a topic that spans several layers works, and what goes wrong with it, goes in a guide.
- **A tool could check it, but does not:** still not an ADR. Write one line in the layer's `ARCHITECTURE.md` or a guide. Mark it "not yet enforced by a tool" when a tool rule is planned, and remove the line once that rule exists. Otherwise, mark it "enforced in review only".
- **Cost of reversal only matters at question 4.** Replacing a library is a migration when it touches many files or modules rely on it, as with Tailwind over CSS-in-JS, Jotai over another store, or Ramda and dayjs. A debated structural choice that is cheap to undo still keeps its reason in an ADR when the debate is worth keeping.

An ADR costs its price once, when the team decides. Day to day, readers reach the records of their scope from the layer's `ARCHITECTURE.md`, through the [index](index.md), and apply them with the guides; they open an ADR only to challenge the rule or understand its reason.

## Write an ADR

1. Copy [`template.md`](template.md) to `NNNN-<scope>-<decision-in-kebab-case>.md`, with `NNNN` the next free number and `<scope>` the record's scope in lowercase (`web` or `ui`).
2. Fill in every section of the template, except `Relates to` when no guide applies. Keep its headings and their order.
3. Add the record to [`index.md`](index.md), under its topic, in the same pull request. Within a topic, rows are grouped by scope: Web, then UI.
4. Open a pull request. Set the status to `Accepted`, or to `Replaces ADR-NNNN` when the record replaces an earlier one.

## What is expected

- **One decision per record.** Two independent decisions make two ADRs.
- **One scope per record:** `Web` or `UI`, as defined in the [glossary](../glossary.md#scope). A decision that holds for both scopes makes one ADR per scope.
- **Title:** the decision, stated as an imperative (`Decode every API response with a JsonDecoder`), repeated after `ADR-NNNN:` in the heading.
- **Context:** the problem, the current practice and why it is not settled. Name the alternatives weighed and why each lost. End with `Settled in`, linking the pull request or review comment where the question was settled, not the Jira ticket; link a Jira ticket only when no pull request exists yet, such as a follow-up. Every link is a clickable Markdown link, never a bare ID.
- **Decision:** the rule, in a few imperative sentences. Use bold for the words that carry the rule.
- **Consequences:** what changes, what it costs and the known exceptions. An ADR is enforced by review only: a rule the CI can enforce goes in a tool, not in an ADR.
- **When to Amend:** the facts that would reopen the decision.
- **Relates to:** links to the guide sections that show how to apply the record, such as [`MIGRATING_FROM_CYPRESS.md`](../../../test-setup/MIGRATING_FROM_CYPRESS.md).
- **No forward reference:** a record never cites a higher-numbered ADR, except in its `Replaced by ADR-NNNN` status.
- **No cross-scope citation:** a record cites only records of its own scope.
- **Cross-references:** link other ADRs and glossary terms with relative links (`[ADR-0015](0015-web-fetch-through-use-fetch-query-and-use-mutation-query.md)`, `[glossary](../glossary.md#feature)`). Define a new term in the glossary rather than in the ADR.
- **Language:** English, short sentences, present tense.

## Change an ADR

- Fix wording, links or facts in place.
- Replace a decision with a new record rather than rewriting it. Set the new record's status to `Replaces ADR-NNNN` and the old record's status to `Replaced by ADR-NNNN`, and update the index.
- When a record is replaced, update the guides listed in its `Relates to` section, and any `ARCHITECTURE.md` line that restates its rule, in the same pull request.
- Delete a record whose rule moves to a tool, a layer's `ARCHITECTURE.md` or a guide: remove the file and its index row, update every link to it (glossary, guides, other ADRs, `ARCHITECTURE.md` files), and say in the pull request where its content went.
