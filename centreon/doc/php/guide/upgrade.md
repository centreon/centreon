# Upgrade — schema and data changes

How a schema or data change ships, and how a legacy upgrade script is written. How to write, run and roll back a migration: [`migrations/README.md`](../../../migrations/README.md).

## Rules

- **Every new schema or data change is a doctrine/migrations class**: a `DdlMigration` or a `DmlMigration` in `migrations/{configuration,realtime}/` or `www/modules/<name>/migrations/`.
- **`www/install/php/Update-<version>.php` scripts and `www/install/sql/*/Update-DB-*.sql` are legacy**: no new change goes there. A change to an existing script follows the rules below.

## How an update runs

[`UpdateCommandHandler`](../../../src/App/Upgrade/Application/Command/UpdateCommandHandler.php) runs, for each pending version, `monitoring_sql`, `php_script`, `configuration_sql`, `php_post_script` and `update_version_information`, then the `realtime` and `configuration` migration sets, then the closing steps. The Centreon Web sets refuse to run while a legacy script is pending.

## Legacy upgrade scripts

Start from [`Update-next.php.tpl`](../../../www/install/php/Update-next.php.tpl) and keep its shape, so that a failed run names the action that failed and can be repeated.

- **One callable per business action.** Set `$errorMessage` to a description of the action before running it, including before `startTransaction()` and `commitTransaction()`.
- **Log every action**, its intent and its outcome, as set in [logging.md — Upgrade scripts](logging.md#upgrade-scripts).
- **Make every action re-entrant**: check the current state before changing it, so that a second run after a partial failure is safe.
- **DML runs in a transaction** guarded by `isTransactionActive()`. DDL is not transactional on MySQL and MariaDB: it runs before the transaction, each statement re-entrant on its own.
- **Reach the database through the `ConnectionInterface` methods** of `$pearDB` and `$pearDBO` ([ADR-0028](../adr/0028-legacy-reach-the-database-from-legacy-code-through-connection-interface.md)). DDL, and DML the query builder cannot express (a joined `UPDATE` or `DELETE`), may be literal SQL, its values still bound through `QueryParameters`.
- **On failure, keep the template's `catch`**: it rolls back and rethrows a `RuntimeException` whose message starts with `UPGRADE - <version>:` and carries `$errorMessage`, with the caught exception as `previous`. Do not return silently, and do not log the `php_script` or `php_post_script` failure yourself: the runner does.
- **An action that writes a [secret](../glossary.md#secret)** wraps its own database calls in a local `try/catch` and throws a generic message without `previous`, before the template's `catch` chains one: a driver message can quote the value, as a duplicate-key error does.

## Pitfalls

- `CentreonDB`, `DatabaseConnection` and `DbalConnectionAdapter` log the driver message themselves before they throw: a failed secret write through them still reaches the log, whatever the script does.
- Legacy scripts cannot be rolled back; a migration can, set by set.
- A fix shipped both as a legacy script on a maintained branch and as a migration runs twice on a platform upgraded through that branch: the migration must be idempotent.
