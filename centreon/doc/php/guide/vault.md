# Vault writes in command handlers

This document describes how a `src/App` command handler orders its vault writes around the transaction the `command.bus` middleware owns ([ADR-0020](../adr/0020-apip-let-the-command-bus-own-the-transaction.md)). The vault is not rolled back with the database, so the order of the writes decides which divergence a failure can leave.

- **Write to the vault before saving.** An unreachable vault then saves nothing.
- **Rethrow when the save fails after the vault write.** The vault keeps a value the database does not reference. The failure is reported once, with the aggregate's identifier and a warning that the vault may diverge, from the place [ADR-0055](../adr/0055-apip-log-only-from-the-src-app-infrastructure-layer.md) allows.
- **Remove a whole vault entry only after the commit**, through an event implementing `App\Shared\Domain\Event\DeliveredAfterCommitInterface`. A rollback then never deletes an entry the database still points to.
- **Keys cleared before the save may be missing after a rollback.** The failure reported on the save covers this divergence.
- **An entry the failing command created itself**, which nothing committed references, may be removed at once when the command fails. The removal is best-effort: the handler goes on when it fails, and the failure is logged once with the aggregate's identifier.
- **A failure of the commit itself**, after the handler returns, leaves the vault ahead of the database. This divergence is accepted.

**Pitfall:** the update and patch handlers of hosts and services, and the patch handler of host templates, log the divergence themselves, at `error` or `warning` depending on the handler, then rethrow the original failure. The create, duplicate and patch handlers also log the failed removal of an entry the failing command created. These logs sit in the Application layer, which ADR-0055 forbids: do not copy them into a new handler.
