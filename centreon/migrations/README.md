# Database migrations

The upgrade engine runs the schema and data changes of Centreon and its modules written as
[doctrine/migrations](https://www.doctrine-project.org/projects/migrations.html) classes, after the legacy scripts.
Every new change is a migration
([ADR-0076](../doc/php/adr/0076-legacy-write-database-changes-as-checked-and-logged-doctrine-migrations.md)).

## Migration sets

Each set is versioned on its own, with its own metadata table:

| Set                                     | Database           | Directory                            | Namespace                                                                            | Metadata table                                              |
| --------------------------------------- | ------------------ | ------------------------------------ | ------------------------------------------------------------------------------------ | ----------------------------------------------------------- |
| `realtime` (`--set=realtime`)           | `centreon_storage` | `centreon/migrations/realtime/`      | `Centreon\Migrations\Realtime`                                                       | `doctrine_migration_versions`                               |
| `configuration` (`--set=configuration`) | `centreon`         | `centreon/migrations/configuration/` | `Centreon\Migrations\Configuration`                                                  | `doctrine_migration_versions`                               |
| a module (`--module=<name>`)            | `centreon`         | `www/modules/<name>/migrations/`     | `<Name>\Migrations` (`centreon-open-tickets` gives `CentreonOpenTickets\Migrations`) | `doctrine_migration_versions_<name>`, dashes as underscores |

A module ships migrations only if its name is made of lowercase letters and digits, starting with a letter, in words
separated by single dashes, at most 35 characters (`centreon-open-tickets`): it names its metadata table and its
namespace. A module directory with migrations and another name, or whose namespace collides with another one when
case is ignored (`foo-1` and `foo1`), is ignored: `status` without `--set`/`--module` reports it as an error and logs
it as a warning.

`centreon:migrations:migrate` without a set runs `realtime`, then `configuration`, then records `centreon.version`
(`config.new/packages/centreon.yaml`) as the platform version, under the rules below. A single set (`--set`) records
nothing, and warns when a version remains to record.

The recorded version never moves backwards, and is left to the legacy scripts once the update wizard has removed
`www/install`, since their pending scripts can no longer be detected.

## Writing a migration

```shell
bin/console.new centreon:migrations:generate --set=configuration --dml --env=dev
bin/console.new centreon:migrations:generate --module=centreon-open-tickets --ddl --env=dev
```

The generated migration fails until written: its empty `getDescription()` makes the runner refuse the whole set,
and its `up()` and `revert()` throw.

Every migration extends one of the two base classes of `App\Upgrade\Infrastructure\Migration`, in the namespace of its
set, alone in a `Version<timestamp>.php` file named after it, at the root of the set directory: the runner refuses the
set when any other file or a subdirectory is there, as Doctrine would never run it.

- `DdlMigration` for schema changes (`CREATE`, `ALTER`, `DROP`...). MySQL commits each DDL statement on its own, so it
  runs outside any transaction and holds a **single statement**, the runner refuses more: a failure leaves the change
  either not applied, or applied but not recorded ([operating](#operating)), never half applied. One `ALTER TABLE` may
  change several columns of a table; two tables take two migrations. A guard is needed only when the change depends on
  the current schema, e.g. never shrink a column: read the one table at stake,
  `$this->connection->createSchemaManager()->introspectTableByUnquotedName('host')`, rather than `$schema`, which
  loads every table of the database. A migration skipping its statement this way leaves a Doctrine warning in the
  upgrade log: "was executed but did not result in any SQL statements".
- `DmlMigration` for data changes (`INSERT`, `UPDATE`, `DELETE`...). It runs in a transaction with its metadata row:
  all or nothing. DDL, transaction control, `CALL`, `PREPARE`, `EXECUTE` and `SET STATEMENT` are rejected, as they
  could silently commit that transaction, and so is a statement run through `$this->connection` that commits it.

Both reject, in `addSql()`, a session setting (`SET foreign_key_checks`, `SET NAMES`, `USE`, `CREATE TEMPORARY
TABLE`...), as it would apply to the next migrations of the run: use a user variable (`@name`). A `DdlMigration` also
rejects transaction control and table locks. A statement run through `$this->connection` escapes these checks: never
change the session that way.

A module set runs on `centreon`. A module owning tables in `centreon_storage` changes them from the same set, by
qualified names: `$this->realtimeTable('mod_bam_reporting')` gives `` `centreon_storage`.`mod_bam_reporting` `` with
the actual database name, and `$this->realtimeDatabase()` the bare name, e.g. to read `information_schema`. Both
databases are on the same server, as everywhere in Centreon: a `DmlMigration` changing both stays all or nothing on
InnoDB tables.

In both, never skip (`skipIf()`, `SkipMigration`): a skipped migration fails the run, as Doctrine would not record it.
Describe the change in `getDescription()`, pass one statement per `addSql()` call, and implement `revert()`,
which `down()` calls. `$schema` is read only: a migration changing it fails, as Doctrine would run the SQL of the
change out of reach of these checks.

The rules of shipping a migration (release, fixes, base SQL, module scripts, secrets) are in the [upgrade
guide](../doc/php/guide/upgrade.md). The engine logs each set and each migration to `<APP_ENV>.upgrade.log`, in the
Centreon log directory, like the legacy scripts. Every line of a run carries its `run_id`: see [correlating
records](../doc/php/guide/logging-operations.md#correlating-records).

## Operating

```shell
bin/console.new centreon:migrations:status [--set=realtime|configuration | --module=<name>] [-v]
bin/console.new centreon:migrations:migrate [--set=realtime|configuration | --module=<name>]
bin/console.new centreon:migrations:rollback <version|prev|first> (--set=realtime|configuration | --module=<name>)
```

- Run them as the web server user (`su - apache -s /bin/bash -c '...'`, `www-data` on Debian): run as root, they
  leave a cache and an upgrade log the wizard and the API cannot write anymore.
- `status` exits with `1` when a set cannot be read or, without `--set`/`--module`, a module directory is ignored, and
  with `2` when `migrate` refuses a set for now (legacy update scripts pending).
- The Centreon Web sets refuse to run while legacy `Update-*.php` scripts are pending: update the platform first, with
  the upgrade wizard or the API.
- A module set only runs once its module is installed, and `status` only lists installed modules.
- A failing migration stops the run: a `DmlMigration` leaves nothing behind, the migrations executed before it stay
  applied, and the next run resumes there. A module left with pending migrations is reported as outdated, even at its
  installed version.
- A crash (timeout, lost connection) between a `DdlMigration` statement and its record leaves the change applied but
  not recorded: the next run fails on it, e.g. `Duplicate column name`. Once the schema is checked to hold the change,
  record it by hand in the metadata table of its set, then run again:
  `INSERT INTO doctrine_migration_versions (version, executed_at, execution_time) VALUES ('Centreon\\Migrations\\Configuration\\Version20260101000000', NOW(), 0)`.
- A rollback is explicit and per set: it reverts the executed migrations versioned after the given one (as `status -v`
  lists it, or its timestamp), whatever order they ran in, after listing them for confirmation (skipped with
  `--no-interaction`). It changes neither `informations.version`, nor `mod_release`, nor the code. The legacy scripts
  stay irreversible.
- A rollback deletes the record of each migration it reverts, so the next run applies it again: a data migration that
  cannot run twice is a [pitfall](../doc/php/guide/upgrade.md#pitfalls).

## Known limits

- Web timeouts and concurrent upgrades: see the pitfalls of the [upgrade guide](../doc/php/guide/upgrade.md#pitfalls).
- After a doctrine/migrations upgrade changing its metadata table, `status` and `rollback` fail until `migrate`
  syncs the table.
- A migration statement holds no semicolon outside its literals and comments: a trigger, procedure, function or event
  with a `BEGIN ... END` body cannot be created through a migration yet.
