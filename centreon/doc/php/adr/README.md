# Architecture Decision Records

An ADR records one decision taken by the PHP team on the backend architecture: the context, the decision, its consequences and the facts that would reopen it. The existing records are listed in the [index](index.md), the only list of ADRs. The terms they use are defined in the [glossary](../glossary.md).

## When to write an ADR

An ADR keeps the memory of a decision: there were alternatives, and the reason for the choice must outlive the discussion. Not every strong rule needs one.

| Kind of rule                                  | Example                                              | Home                                                                |
| --------------------------------------------- | ---------------------------------------------------- | ------------------------------------------------------------------- |
| A fact: this is how it works                  | Modules are copied into `www/modules/` at build time | The layer's `ARCHITECTURE.md`, or a [guide](../guide/README.md)     |
| A convention with no real debate              | One test file per tested class                       | One line in the layer's `ARCHITECTURE.md`, or in the guide          |
| A rule a tool can check                       | Enum names end with `Enum`                           | The tool (PHPStan, deptrac, Rector, PHP CS Fixer): its config rules |
| A decision with alternatives and consequences | The bus handles transactions, not the handlers       | An ADR                                                              |

An ADR costs its price once, when the team decides. Day to day, readers reach the records of their scope from the layer's `ARCHITECTURE.md`, through the [index](index.md), and apply them with the guides; they open an ADR only to challenge the rule or understand its reason.

## Write an ADR

1. Copy [`template.md`](template.md) to `NNNN-<scope>-<decision-in-kebab-case>.md`, with `NNNN` the next free number and `<scope>` the record's scope in lowercase (`apip`, `core` or `legacy`).
2. Fill in every section of the template, except `Relates to` when no guide applies. Keep its headings and their order.
3. Add the record to [`index.md`](index.md), under its topic, in the same pull request. Within a topic, rows are grouped by scope: APIP, then Core, then Legacy.
4. Open a pull request. Set the status to `Accepted`, or to `Replaces ADR-NNNN` when the record replaces an earlier one.

## What is expected

- **One decision per record.** Two independent decisions make two ADRs.
- **One scope per record:** `APIP`, `Core` or `Legacy`, as defined in the [glossary](../glossary.md#scope). A decision that holds for several scopes makes one ADR per scope. A record before ADR-0016 may list several scopes.
- **Title:** the decision, stated as an imperative (`Name a Transformer after the object it produces`), repeated after `ADR-NNNN:` in the heading.
- **Context:** the problem, the current practice and why it is not settled. Name the alternatives weighed and why each lost. End with `Settled in`, linking the pull request or review comment where the question was settled, not the Jira ticket; link a Jira ticket only when no pull request exists yet, such as a follow-up. Every link is a clickable Markdown link, never a bare ID. A record before ADR-0016 may lack the `Settled in` line.
- **Decision:** the rule, in a few imperative sentences. Use bold for the words that carry the rule.
- **Consequences:** what changes, what it costs, the known exceptions, and how the rule is enforced (tooling, or review only).
- **When to Amend:** the facts that would reopen the decision.
- **Relates to:** links to the [guide](../guide/) sections that show how to apply the record, with their code examples.
- **No forward reference:** a record never cites a higher-numbered ADR, except in its `Replaced by ADR-NNNN` status.
- **No cross-scope citation:** a record cites only records of its own scope; a Core or Legacy record may also cite an APIP record or ADR-0010.
- **Cross-references:** link other ADRs and glossary terms with relative links (`[ADR-0012](0012-apip-change-aggregate-internals-through-the-root.md)`, `[glossary](../glossary.md#aggregate)`). Define a new term in the glossary rather than in the ADR.
- **Language:** English, short sentences, present tense.

## Change an ADR

- Fix wording, links or facts in place.
- Replace a decision with a new record rather than rewriting it. Set the new record's status to `Replaces ADR-NNNN` and the old record's status to `Replaced by ADR-NNNN`, and update the index.
- When a record is replaced, update the guides listed in its `Relates to` section, and any `ARCHITECTURE.md` line that restates its rule, in the same pull request.
