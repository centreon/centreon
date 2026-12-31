# ADR-0014: Change one aggregate per command, and let other aggregates react through events

- **Status:** Accepted
- **Date:** 2026-10-21
- **Scope:** APIP

## Context

An aggregate is one transactional, consistent unit ([glossary](../glossary.md#aggregate)), and a transactional command runs in one transaction ([glossary](../glossary.md#command)). A `NonTransactionalCommand` is the exception: it bypasses `DoctrineTransactionMiddleware`. The question is whether a command may change several aggregates.

Three cases were raised against a strict rule:

- Mass changes update many objects of the same type at once.
- Poller creation also creates the Engine and Broker configurations, which can also be created on their own today, and all of it rolls back together.
- Host creation deploys the host's services, while services can also be created on their own.

The answers: if the configurations must roll back with the poller, they belong in the poller aggregate, to be changed through its root ([aggregate root](../glossary.md#aggregate-root)) once they move to the new architecture. Service deployment need not make host creation fail, so it is not transactional with it and belongs in an event handler. Writing a log after a change is the same: an event, not the same handler.

## Decision

Make a command change **one aggregate**. Changing **several instances of the same aggregate type** in one command is allowed (mass changes). Effects on other aggregates, such as deploying services or writing logs, happen **in event handlers** reacting to the command's event, not in the command handler.

This is the **default rule to tend toward, not an absolute ban**: when a case is genuinely blocked, a command changing several aggregate types is acceptable and is justified in review.

## Consequences

- When two objects must always change and roll back together, they likely belong to the same aggregate, and the change goes through its root.
- A command handler dispatches an event for follow-up work instead of calling other aggregates' repositories.
- Event follow-up work runs in the command's transaction by default. Events whose handlers must run after commit must implement `DeliveredAfterCommitInterface` or use an asynchronous transport. A handler failure can roll back the command. Outbox or saga patterns are needed only when asynchronous follow-up can diverge from the command.
- Accepted exception until that move: poller creation creates the Engine and Broker configurations in an event handler that runs in the command's transaction, so they roll back together while they are not yet part of the poller aggregate.

## When to Amend

- Events are processed asynchronously, and consistency between a command and its follow-ups becomes a real problem (outbox, saga).
- Several exceptions accumulate and show that the aggregate boundaries are wrong.
