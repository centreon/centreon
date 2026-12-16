# Upgrade

How a schema or data change reaches a platform, and what goes wrong. Generating, running and rolling back migrations is
in [`migrations/README.md`](../../../migrations/README.md).

## Rules

- Every new schema or data change is a Doctrine migration: `DdlMigration` for the schema, `DmlMigration` for the data,
  as [ADR-0076](../adr/0076-legacy-write-database-changes-as-checked-and-logged-doctrine-migrations.md) decides. Add
  no new `Update-*.php`, `Update-DB-*.sql`, `Update-CSTG-*.sql` or module `upgrade/<version>/` script; when changing an
  existing `Update-*.php` script, follow
  [ADR-0041](../adr/0041-legacy-write-upgrade-scripts-as-logged-re-entrant-actions.md).
- A released migration deleted or renamed makes a platform where it ran refuse to upgrade until it is restored
  ([ADR-0076](../adr/0076-legacy-write-database-changes-as-checked-and-logged-doctrine-migrations.md)).
  A migration fix shipped on a maintained branch is forward-ported with the same class name, in a release published no
  later than the maintenance one.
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

## How a platform update runs

The update API ([`UpdateCommandHandler`](../../../src/App/Upgrade/Application/Command/UpdateCommandHandler.php)) runs, in
order:

1. For each pending version, the legacy steps: `monitoring_sql`, `php_script`, `configuration_sql`, `php_post_script`,
   `update_version_information`.
2. The `realtime` then `configuration` sets, then the record of `centreon.version`.
3. The backup and removal of `www/install`, when present.
4. The closing steps, each run even after another failed: the modules (their legacy scripts, then their set), the
   widgets, the engine context, the cache clear.

The upgrade wizard (`www/install/step_upgrade/`) runs the same steps across its pages: it creates the engine context
before the modules, and updates the widgets at its last step.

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
- **Module sets target `centreon` only**: a module table in `centreon_storage` cannot change through a migration
  ([README](../../../migrations/README.md#known-limits)).
- **Web timeouts.** The wizard and the Extension Manager run migrations behind a web request: keep them short
  ([README](../../../migrations/README.md#known-limits)).
- **Irreversible legacy scripts.** A migration rollback reverts its set only, and changes neither the recorded version
  nor the code ([README](../../../migrations/README.md#operating)).
- **Console user.** Run the consoles as the web server user, or the cache and the upgrade log become unwritable for
  the wizard and the API ([README](../../../migrations/README.md#operating)).
- **Concurrent upgrades.** Do not migrate a module with the console while the platform is being updated: a module set
  only takes its own lock ([README](../../../migrations/README.md#known-limits)).
