# ADR-0076: Write database changes as Doctrine migrations that the engine checks and logs

- **Status:** Accepted
- **Date:** 2026-11-29
- **Scope:** Legacy

## Context

Database changes ship as `www/install/php/Update-<version>.php` scripts and `Update-DB-*.sql` / `Update-CSTG-*.sql` files, and as `upgrade/<version>/` scripts for modules. A PHP script runs whole once per version, an SQL file resumes per query, none can be reverted, and the tracing of a script depends on the author calling `LoggerUpgrade` ([logging guide](../guide/logging.md#upgrade-scripts)).

The upgrade engine runs on `doctrine/migrations`. It records each migration once executed, resumes after a failure, and reverts on demand. Doctrine alone accepts any class, runs DDL inside transactions that MySQL silently commits, and writes no platform context to the logs.

The alternatives weighed:

- **Keep `Update-*.php` for every change.** No per-change tracking, no rollback, and modules keep a separate mechanism.
- **Plain Doctrine migrations, extending `AbstractMigration`.** Nothing stops a DDL statement from breaking the atomicity of a data change, nor a misplaced class from being silently ignored, and nothing ties the logs to the upgrade lifecycle.

Settled in [#12170](https://github.com/centreon/centreon/pull/12170).

## Decision

Every new schema or data change is a **Doctrine migration of the upgrade engine**. Write no change in `Update-next.php`, and add no `Update-DB-*.sql` or `Update-CSTG-*.sql` file nor module `upgrade/<version>/` script: they are legacy, and [ADR-0041](0041-legacy-write-upgrade-scripts-as-logged-re-entrant-actions.md) governs the existing `Update-*.php` scripts. A release still ships `Update-next.php` as its `Update-<version>.php`. A module change to its `centreon_storage` tables stays an `upgrade/<version>/` script: a module set reaches the `centreon` database only.

- **Split schema and data changes:** a `DdlMigration` holds a single idempotent statement, a `DmlMigration` runs in a transaction.
- **Let the engine log:** describe the change in `getDescription()`, do not log the statements nor a secret, trace a decision with `$this->write()` and a degraded outcome with `$this->warnIf()`.
- **Never delete nor rename a released migration:** forward-port a fix with the same class name, and make a change shipped both as a legacy script and as a migration idempotent.

## Consequences

- The engine refuses a migration that breaks the conventions: wrong base class, namespace or file name, or an empty description, before creating any metadata table. `DmlMigration` and `DdlMigration` reject the statements they cannot run safely, and `addSql()` is final in both.
- The upgrade log reads as one with the legacy scripts: the lines of a set carry `event`, `status`, `version` and `step`.
  - Each set runs as an upgrade step (`migrations:realtime`, `migrations_rollback:configuration`), logged through `UpgradeLoggerInterface` as `upgrade.step`, `upgrade.step_completed` (with `duration_ms`) or `upgrade.step_failure`.
  - Each Doctrine log line becomes an `upgrade.migration` line of that step, the description and duration of a migration included.
- The engine runs on a dedicated connection, without `server_version` nor the primary/replica split: DBAL detects the actual server (MySQL or MariaDB), which the schema introspection relies on. The DoctrineBundle connections declare `DATABASE_SERVER_VERSION`, a MariaDB server by default.
- A failed write to the upgrade log never fails an upgrade, as with `LoggerUpgrade`. The file is group-writable (`0664`).
- Idempotency, revert scripts and the relevance of the traced decisions are checked in review only.
- The usage details live in [`migrations/README.md`](../../../migrations/README.md).

## When to Amend

- Doctrine migrations gain native per-statement transaction handling on MySQL and MariaDB, making the DDL/DML split unnecessary.
- The DoctrineBundle connections declare the actual server version, making the detection on the dedicated connection unnecessary.
- Module sets reach `centreon_storage`, ending the exception for module scripts.
- The legacy scripts are decommissioned: a release no longer ships an `Update-<version>.php`.
- The upgrade log moves to another sink or format, such as structured JSON shipped to a central platform.

## Relates to

- [upgrade.md — Rules](../guide/upgrade.md#rules)
