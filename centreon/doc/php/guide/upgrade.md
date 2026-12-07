# Upgrade

How a schema or data change reaches a platform, and what goes wrong. Generating, running and rolling back migrations is
in [`migrations/README.md`](../../../migrations/README.md).

## Rules

- Every new schema or data change is a Doctrine migration: `DdlMigration` for the schema, `DmlMigration` for the data,
  as [ADR-0076](../adr/0076-legacy-write-database-changes-as-checked-and-logged-doctrine-migrations.md) decides. Add
  no new `Update-*.php` script nor `Update-DB-*.sql` file; when changing an existing one, follow
  [ADR-0041](../adr/0041-legacy-write-upgrade-scripts-as-logged-re-entrant-actions.md).
- Never delete or rename a released migration: a platform where it ran refuses to upgrade until it is restored.
  Forward-port a fix shipped on a maintained branch with the **same class name**, in a release published no later than
  the maintenance one.
- A change shipped both as a legacy script (maintained branch) and as a migration runs twice on a platform upgraded
  through that branch: make the migration idempotent.
- Never add the change of a migration to the base SQL (`www/install/createTables.sql`, `insertBaseConf.sql`...): a
  fresh install creates the schema with it, then runs every migration.
- Once a module ships migrations, its `install.sql` is frozen the same way. Its `uninstall.sql` still drops everything
  the module owns, migrations included: an uninstallation forgets them without reverting them, so that a reinstallation
  runs them all again.
- A fixed module `upgrade.sql` must be idempotent: a failed version resumes after its last successful query, and an
  `upgrade.sql` whose executed queries changed is refused until restored, or replayed whole once its
  `module_upgrade_progress:<name>` option is deleted.
- Never write a secret in a migration: a failing statement can quote its values in the upgrade log. Secrets go through
  the vault.
- Do not log the statements: the engine logs each set and each migration. Trace a decision the migration takes with
  `$this->write()`, a degraded but accepted outcome with `$this->warnIf()`.

## How a platform update runs

The update API ([`UpdateCommandHandler`](../../../src/App/Upgrade/Application/Command/UpdateCommandHandler.php)) and
the upgrade wizard (`www/install/step_upgrade/`) run, in order:

1. For each pending version, the legacy steps: `monitoring_sql`, `php_script`, `configuration_sql`, `php_post_script`,
   `update_version_information`.
2. The `realtime` then `configuration` sets, then the record of `centreon.version`.
3. The closing steps: the modules (their legacy scripts, then their set), the widgets, the cache clear.

- The web sets refuse to run while legacy scripts are pending.
  [`Update-next.php`](../../../www/install/php/Update-next.php.tpl) holds back the recorded version on development
  builds.
- A module upgrade from the Extension Manager runs its legacy scripts, then its set.

## Pitfalls

- **Re-entrancy.** A `DdlMigration` runs outside any transaction: one idempotent statement, guarded by reading the
  table at stake ([README](../../../migrations/README.md#writing-a-migration)).
- **Session settings** (`SET foreign_key_checks`, `SET NAMES`, `USE`) would apply to the next migrations: `addSql()`
  rejects them, and `$this->connection` must never run them.
- **No `BEGIN ... END` body**: a trigger, procedure, function or event cannot be created through a migration
  ([README](../../../migrations/README.md#known-limits)).
- **Module sets target `centreon` only**: a module table in `centreon_storage` cannot change through a migration.
- **Web timeouts.** The wizard and the Extension Manager run migrations behind a web request: keep them short.
- **Irreversible legacy scripts.** A migration rollback reverts its set only, and changes neither the recorded version
  nor the code ([README](../../../migrations/README.md#operating)).
- **Console user.** Run the consoles as the web server user, or the cache and the upgrade log become unwritable for
  the wizard and the API.
- **Concurrent upgrades.** Do not migrate a module with the console while the platform is being updated: a module set
  only takes its own lock. The Extension Manager takes the update lock.
