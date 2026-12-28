# Upgrade

How a schema or data change reaches a platform, and what goes wrong. Generating, running and rolling back migrations is
in [`migrations/README.md`](../../../migrations/README.md).

## Rules

- A schema or data change is still written as a legacy script: `Update-next.php`, shaped as set in
  [Legacy upgrade scripts](#legacy-upgrade-scripts). A Doctrine migration
  (`DdlMigration` for the schema, `DmlMigration` for the data) follows
  [ADR-0076](../adr/0076-legacy-write-database-changes-as-checked-and-logged-doctrine-migrations.md).
- A released migration deleted or renamed makes a platform where it ran refuse to upgrade until it is restored
  ([ADR-0076](../adr/0076-legacy-write-database-changes-as-checked-and-logged-doctrine-migrations.md)).
  A migration fix shipped on a maintained branch is forward-ported with the same class name, in a release published no
  later than the maintenance one: a platform upgrading from that maintenance release to a version without the class
  refuses to upgrade.
- A fix shipped both as a legacy script on a maintained branch and as a migration runs twice on a platform upgraded
  through that branch: the migration must be idempotent
  ([ADR-0076](../adr/0076-legacy-write-database-changes-as-checked-and-logged-doctrine-migrations.md)).
- The engine logs each set and each migration, its description and duration included: a migration logs only the
  decisions it takes (`$this->write()`, a skip included) and a degraded but accepted outcome (`$this->warnIf()`)
  ([ADR-0076](../adr/0076-legacy-write-database-changes-as-checked-and-logged-doctrine-migrations.md)).
- A module migration names its `centreon_storage` tables with `realtimeTable()`: never a hardcoded database name,
  which a platform may have changed, nor a `USE`, which the engine refuses.
- Never add the change of a migration to the base SQL (`www/install/createTables.sql`, `insertBaseConf.sql`...): a
  fresh install creates the schema from these files, then runs every migration.
- Once a module ships migrations, never add the change of one of them to its `install.sql` either. Its `uninstall.sql`
  still drops everything the module owns, what its migrations created included: the uninstallation forgets the executed
  migrations without reverting them, so that a reinstallation runs them all again.
- A fixed module `upgrade.sql` must be idempotent: a failed version resumes after its last successful query, and an
  `upgrade.sql` whose executed queries changed is refused until restored, or replayed whole once its
  `module_upgrade_progress:<name>` option is deleted.
- Never log a secret
  ([ADR-0076](../adr/0076-legacy-write-database-changes-as-checked-and-logged-doctrine-migrations.md)),
  nor write one in a migration: a failing statement can quote its values in the upgrade log. Secrets go through the
  vault.

## How a platform update runs

The update API ([`UpdatePlatformCommandHandler`](../../../src/App/Upgrade/Application/Command/UpdatePlatformCommandHandler.php))
runs, in order:

1. For each pending version, the legacy steps: `monitoring_sql`, `php_script`, `configuration_sql`, `php_post_script`,
   `update_version_information`.
2. The `realtime` then `configuration` sets, then the record of the platform version in `informations.version`.
3. The backup and removal of `www/install`, when present.
4. The closing steps, each run even after another failed: the modules (their legacy scripts, then their set), the
   widgets, the engine context, the cache clear.

The upgrade wizard (`www/install/step_upgrade/`) runs the same steps across its pages: it creates the engine context
before the modules, and updates the widgets at its last step.

- The web sets refuse to run while legacy scripts are pending ([README](../../../migrations/README.md#operating)).
  `Update-next.php` holds back the recorded version on development builds.
- A module upgrade from the Extension Manager runs its legacy scripts, then its set.

## Legacy upgrade scripts

Start from [`Update-next.php.tpl`](../../../www/install/php/Update-next.php.tpl) and keep its shape, so that a failed
run names the action that failed and can be repeated.

- **One callable per business action.** Set `$errorMessage` to a description of the action before running it, including
  before `startTransaction()` and `commitTransaction()`.
- **Log every action**, its intent and its outcome, and keep a [secret](../glossary.md#secret) out of a failure, as set
  in [logging.md — Upgrade scripts](logging.md#upgrade-scripts).
- **Make every action re-entrant**: check the current state before changing it, so that a second run after a partial
  failure is safe.
- **DML runs in a transaction** guarded by `isTransactionActive()`. DDL is not transactional on MySQL and MariaDB: it
  runs before the transaction, each statement re-entrant on its own.
- **Reach the database through the `ConnectionInterface` methods** of `$pearDB` and `$pearDBO`
  ([ADR-0028](../adr/0028-legacy-reach-the-database-from-legacy-code-through-connection-interface.md)).
- **On failure, keep the template's `catch`**: it rolls back and rethrows a `RuntimeException` whose message starts with
  `UPGRADE - <version>:` and carries `$errorMessage`, with the caught exception as `previous`. Do not return silently,
  and do not log the `php_script` or `php_post_script` failure yourself: the runner does.

## Pitfalls

- `CentreonDB`, `DatabaseConnection` and `DbalConnectionAdapter` log the driver message themselves before they throw: a
  failed secret write through them still reaches the log, whatever the script does.

- **Re-entrancy.** A `DdlMigration` runs outside any transaction: one idempotent statement, guarded by reading the
  table at stake ([README](../../../migrations/README.md#writing-a-migration)).
- **Session settings** (`SET foreign_key_checks`, `SET NAMES`, `USE`) would apply to the next migrations: `addSql()`
  rejects them, and `$this->connection` must never run them
  ([README](../../../migrations/README.md#writing-a-migration)).
- **No `BEGIN ... END` body**: a trigger, procedure, function or event cannot be created through a migration
  ([README](../../../migrations/README.md#known-limits)).
- **Module sets run on `centreon`**: reach a `centreon_storage` table through `realtimeTable()`, never a hardcoded
  database name ([README](../../../migrations/README.md#writing-a-migration)).
- **Web timeouts.** The wizard, the update API and the Extension Manager run migrations behind a web request: a long
  change on a large table can hit the web server timeout, which the console does not have. Keep them short.
- **Irreversible legacy scripts.** A migration rollback reverts its set only, and changes neither the recorded version
  nor the code ([README](../../../migrations/README.md#operating)).
- **Console user.** Run the consoles as the web server user, or the cache and the upgrade log become unwritable for
  the wizard and the API ([README](../../../migrations/README.md#operating)).
- **Concurrent upgrades.** A module set takes the update lock as well as its own: the console refuses to migrate a
  module while the platform is being updated, unless the module change holding that lock started it. The Extension
  Manager takes the update lock and refuses after a minute. The wizard takes it for the legacy scripts and for each
  module, and its web sets take it in the console they run in: it is released between two steps of the wizard.
