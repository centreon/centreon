# ADR-0076: Write a Doctrine migration the way the engine checks and logs it

- **Status:** Accepted
- **Date:** 2026-11-29
- **Scope:** Legacy

## Context

Database changes ship as `www/install/php/Update-<version>.php` scripts and `Update-DB-*.sql` / `Update-CSTG-*.sql` files, and as `upgrade/<version>/` scripts for modules. A PHP script runs whole once per version, an SQL file resumes per query, none can be reverted, and the tracing of a script depends on the author calling `LoggerUpgrade` ([logging guide](../guide/logging.md#upgrade-scripts)).

The upgrade engine runs on `doctrine/migrations`. It records each migration once executed, resumes after a failure, and reverts on demand. Doctrine alone accepts any class, runs DDL inside transactions that MySQL silently commits, and writes no platform context to the logs.

The alternatives weighed:

- **Keep `Update-*.php` for every change.** No per-change tracking, no rollback, and modules keep a separate mechanism; a legacy script written after a migration it depends on fails on a platform skipping both versions.
- **Plain Doctrine migrations, extending `AbstractMigration`.** Nothing stops a DDL statement from breaking the atomicity of a data change, nor a misplaced class from being silently ignored, and nothing ties the logs to the upgrade lifecycle.
- **Idempotent migrations.** A guard on every statement, for a crash between a DDL statement and its metadata row: rare, and repaired by recording the migration by hand.

The engine was settled in [#12170](https://github.com/centreon/centreon/pull/12170), keeping the legacy scripts as the rule in [#12915](https://github.com/centreon/centreon/pull/12915); migrations were made mandatory for every new change in [#13304](https://github.com/centreon/centreon/pull/13304), once the engine ran the migrations of every update path (API, wizard, module upgrade).

## Decision

Every new schema or data change is a Doctrine migration: no new `Update-*.php`, `Update-DB-*.sql` or `Update-CSTG-*.sql`, nor a module `upgrade/<version>/` in a module that ships migrations. The shipped legacy scripts still run first, and a fix to a shipped `Update-<version>.php` follows [ADR-0041](0041-legacy-write-upgrade-scripts-as-logged-re-entrant-actions.md). A migration follows these rules:

- **Split schema and data changes:** a `DmlMigration` runs in a transaction with its metadata row, all or nothing. A `DdlMigration` holds a single statement, as MySQL commits DDL on its own: a failure leaves the change either not applied, replayed by the next run, or applied but not recorded, recorded by hand. Two statements could leave a half-applied change that only a manual repair of the schema undoes.
- **Let the engine log:** describe the change in `getDescription()`, do not log the statements nor a secret, trace a decision with `$this->write()` and a degraded outcome with `$this->warnIf()`.
- **Never delete nor rename a released migration:** forward-port a fix with the same class name.
- **Record a change shipped twice:** a fix shipped as a legacy script on a maintained branch, and as a migration on the development branch, is recorded as executed by that legacy script, so that the engine never replays it. The migration class ships on every branch with the engine, which refuses an executed migration it does not have.

## Consequences

- The engine refuses a migration that breaks the conventions: wrong base class, namespace or file name, or an empty description, before creating any metadata table. `DmlMigration` and `DdlMigration` reject the statements they cannot run safely, and `addSql()` is final in both.
- The upgrade log reads as one with the legacy scripts: the lines of a set carry `event`, `status`, `version` and `step`.
  - Each set runs as an upgrade step (`migrations:realtime`, `migrations_rollback:configuration`), logged through `UpgradeLoggerInterface` as `upgrade.step`, `upgrade.step_completed` (with `duration_ms`) or `upgrade.step_failure`.
  - Each Doctrine log line becomes an `upgrade.migration` line of that step, the description and duration of a migration included.
- The engine runs on a dedicated connection, without `server_version` nor the primary/replica split: DBAL detects the actual server (MySQL or MariaDB), which the schema introspection relies on. The DoctrineBundle connections declare `DATABASE_SERVER_VERSION`, a MariaDB server by default.
- A failed write to the upgrade log never fails an upgrade, as with `LoggerUpgrade`. The file is group-writable (`0664`).
- The CI refuses a pull request adding an `Update-*.php`, `Update-DB-*.sql` or `Update-CSTG-*.sql`, unless labelled `skip-update-files-check`; a fix to an existing one passes.
- A release no longer adds an `Update-<version>.php`: the engine records the version of the code base when no legacy script is pending.
- A `DdlMigration` applied but not recorded fails on replay, such as on an existing column, until an operator records it by hand.
- Revert scripts, the record of a change shipped twice and the relevance of the traced decisions are checked in review only.
- The usage details live in [`migrations/README.md`](../../../migrations/README.md).

## When to Amend

- Doctrine migrations gain native per-statement transaction handling on MySQL and MariaDB, making the DDL/DML split unnecessary.
- The DoctrineBundle connections declare the actual server version, making the detection on the dedicated connection unnecessary.
- The upgrade log moves to another sink or format, such as structured JSON shipped to a central platform.

## Relates to

- [upgrade.md — Rules](../guide/upgrade.md#rules)
