# PHP tests

How to run the PHP test suites. How to write a test: [`doc/php/guide/testing.md`](../../doc/php/guide/testing.md).

## Suites

Run from `centreon/`, after `composer install`.

| Suite              | Path                                                | Command                         | Needs                      |
| ------------------ | --------------------------------------------------- | ------------------------------- | -------------------------- |
| Legacy + Core unit | `tests/php/*` except `App/` and `Core/Integration/` | `composer test` (Pest runner)   | nothing                    |
| App unit           | `tests/php/App/` except `*/Infrastructure/`         | `composer test:new`             | [Linux](#linux)            |
| App integration    | `tests/php/App/*/Infrastructure/`                   | `composer test:new:integration` | [Linux](#linux), [DB](#db) |
| Core integration   | `tests/php/Core/Integration/`                       | `composer test:core`            | [Linux](#linux), [DB](#db) |

Each suite has its own PHPUnit configuration: `phpunit.xml`, `phpunit.new.xml`, `phpunit.new.integration.xml`, `phpunit.core-integration.xml`. `composer test:new:wip` runs the App unit tests in the `wip` group.

## One file or one test

Append the arguments after `--`:

```bash
composer test -- tests/php/Core/Host
composer test:new -- tests/php/App/Shared/Domain
composer test:new -- --filter HostNameTest
```

A path replaces the suite's folder list and its exclusions: `composer test:new -- tests/php/App/<Context>` also runs that context's `Infrastructure/` tests, which need a [DB](#db). Pass its `Application/` and `Domain/` folders instead.

## Linux

Every suite but `composer test` boots a Symfony kernel, which writes to fixed paths: `/var/cache/centreon/symfony`, `/var/cache/centreon/symfony.new` and `/var/log/centreon`. They must exist and be writable by the user running the tests, which needs root to set up. On macOS, or without root, run these suites in CI.

`config/centreon.config.php` must exist: copy it from `config/centreon.config.php.template`.

The CI jobs `backend-unit-test` and `backend-integration-test` of [`.github/workflows/web.yml`](../../../.github/workflows/web.yml) are the reference setup.

## DB

The integration suites need a MySQL 8.4 or MariaDB 11.8 server. The connection is read from [`.env.test`](../../.env.test). Override it in `.env.test.local`, which git ignores:

- `hostCentreon`, `hostCentstorage`, `port`, `user`, `password`: the server and the test user.
- `rootUser`, `rootPassword`: an account that can create databases; default `root` with the `password` value.
- `DATABASE_SERVER_VERSION`: `8` for MySQL; the default targets MariaDB.

[`integration-bootstrap.php`](integration-bootstrap.php) creates the `db` and `dbcstg` databases, grants them to `user`, and loads `www/install/*.sql` when they are empty. Each test rolls back its writes.

`composer test:core` also reads the connection from `centreon.conf.php` under `_CENTREON_ETC_`; CI writes it from `www/install/var/configFileTemplate`.

To start from a clean schema, drop both databases; the next run recreates them.
