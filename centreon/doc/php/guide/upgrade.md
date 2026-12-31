# Upgrade

How a schema or data change reaches a platform, and what goes wrong. Generating, running and rolling back migrations is
in [`migrations/README.md`](../../../migrations/README.md).

## Rules

- A schema or data change is a Doctrine migration (`DdlMigration` for the schema, `DmlMigration` for the data),
  following [ADR-0076](../adr/0076-legacy-write-database-changes-as-checked-and-logged-doctrine-migrations.md): the
  CI refuses a new `Update-*.php`, `Update-DB-*.sql` or `Update-CSTG-*.sql`. Only a fix to a shipped legacy script,
  or the script of a maintained branch, stays legacy, and follows [Legacy upgrade scripts](#legacy-upgrade-scripts).
- A released migration deleted or renamed makes a platform where it ran refuse to upgrade until it is restored
  ([ADR-0076](../adr/0076-legacy-write-database-changes-as-checked-and-logged-doctrine-migrations.md)).
  A migration fix shipped on a maintained branch is forward-ported with the same class name, in a release published no
  later than the maintenance one: a platform upgrading from that maintenance release to a version without the class
  refuses to upgrade.
- A fix shipped as a legacy script on a maintained branch and as a migration on the development branch would run
  twice on a platform upgraded through that branch, as the engine reads only its metadata table: the legacy script
  records the migration as executed
  ([ADR-0076](../adr/0076-legacy-write-database-changes-as-checked-and-logged-doctrine-migrations.md),
  [how](#shipping-a-fix-on-a-maintained-branch)).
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
- A module upgrade from the Extension Manager runs its legacy scripts, then its set.

## Shipping a fix on a maintained branch

The migration is written on the development branch first, then the maintained branch ships the same change in its
legacy script. The legacy scripts run before the engine, so the script creates the metadata table when missing, before
its transaction: a `CREATE TABLE` commits implicitly. It then records the migration as executed in the transaction of
the change, so both commit together. The metadata table is the one of the set
([README](../../../migrations/README.md#migration-sets)), in its database.

- **With the engine** (`migrations/` present): the migration class ships too, unchanged, in its set directory, on
  every maintained branch with the engine a platform can upgrade to. The engine refuses to run when its metadata table
  holds a migration it does not have: without the class, the next update would fail.
- **Without the engine:** the class is not shipped.

```sql
CREATE TABLE IF NOT EXISTS `doctrine_migration_versions` (
  `version` VARCHAR(191) NOT NULL,
  `executed_at` DATETIME DEFAULT NULL,
  `execution_time` INT DEFAULT NULL,
  PRIMARY KEY (`version`)
);
INSERT IGNORE INTO `doctrine_migration_versions` (`version`, `executed_at`, `execution_time`)
VALUES ('Centreon\\Migrations\\Configuration\\Version20261218170003', NOW(), 0);
```

Record only a migration already merged on the development branch, under its exact class name: a recorded migration
the engine does not have blocks every later update. In PHP, bind the version as a parameter: a backslash lost to a
PHP string records a name the engine does not know.

## Legacy upgrade scripts

A fix to a shipped `Update-<version>.php`, and the script of a maintained branch, keep the shape of the shipped scripts,
so that a failed run names the action that failed and can be repeated.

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
- **On failure, keep the shipped scripts' `catch`**: it rolls back and rethrows a `RuntimeException` whose message
  starts with `UPGRADE - <version>:` and carries `$errorMessage`, with the caught exception as `previous`. Do not return
  silently, and do not log the `php_script` or `php_post_script` failure yourself: the runner does.

## Pitfalls

- `CentreonDB`, `DatabaseConnection` and `DbalConnectionAdapter` log the driver message themselves before they throw: a
  failed secret write through them still reaches the log, whatever the script does.
- **DDL outside transactions.** MySQL commits a `DdlMigration` statement on its own, before the engine records the
  migration: a crash in between leaves it applied but not recorded, and the next run fails on it until it is recorded
  by hand ([README](../../../migrations/README.md#operating)).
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
- **A data change that cannot be undone nor run twice**, such as decoding values: its `revert()` leaves the data and
  says so through `$this->write()`. A rollback still deletes its record, so the next run would change the data a second
  time: before running again, record it by hand in the metadata table of its set
  ([README](../../../migrations/README.md#operating)).
- **Console user.** Run the consoles as the web server user, or the cache and the upgrade log become unwritable for
  the wizard and the API ([README](../../../migrations/README.md#operating)).
- **Concurrent upgrades.** A module set takes the update lock as well as its own: the console refuses to migrate a
  module while the platform is being updated, unless the module change holding that lock started it. The Extension
  Manager takes the update lock and refuses after a minute. The wizard takes it for the legacy scripts and for each
  module, and its web sets take it in the console they run in: it is released between two steps of the wizard.
