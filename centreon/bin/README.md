# Command-line scripts

How to run the scripts of `bin/`. Packaging installs them in `/usr/share/centreon/bin/`. PHP scripts carry a
`@PHP_BIN@` shebang, replaced with `/usr/bin/php`: in a checkout, run them with `php bin/<script>` from `centreon/`.

## Consoles

| Script            | Runs                                                                                             |
| ----------------- | ------------------------------------------------------------------------------------------------ |
| `bin/console.new` | `src/App` commands, including `centreon:migrations:*` ([`migrations/`](../migrations/README.md)) |
| `bin/console`     | `src/Core` and legacy Symfony commands                                                           |
| `bin/migration`   | `src/Core` commands tagged `script.command`, e.g. copy commands or media to another platform     |

Which kernel each console boots: [`ARCHITECTURE.md`](../ARCHITECTURE.md#kernels).

```bash
php bin/console.new list
php bin/console.new <command> --help
```

## CLAPI

`bin/centreon` is CLAPI, the legacy configuration command line. Read the CLAPI line of
[`www/ARCHITECTURE.md`](../www/ARCHITECTURE.md#zones) before scripting it. It runs on an installed platform: it reads
`config/centreon.config.php` (in a checkout, copy it from `config/centreon.config.php.template`) and
`centreon.conf.php` from `_CENTREON_ETC_`.

```bash
php bin/centreon -h
php bin/centreon -u <login> -p <password> -o <object> -a <action> -v "<values>"
```

## Maintenance scripts

The other PHP scripts run on an installed platform: by hand, from another script or from the installer. All but
`centreon-sanitize-images.php` read `config/centreon.config.php`.

| Language | Scripts                                                                                                                                                                                                                                |
| -------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| PHP      | `centreon-partitioning.php`, `centreon-remove-duplicate-host-service-relations.php`, `centreon-sanitize-images.php`, `generateSqlLite`, `migrateCredentials.php`, `revertCredentials.php`, `migrateWikiPages.php`                      |
| Perl     | `centFillTrapDB`, `centreon_health`, `centreon_old_graphs`, `centreon_trap_send`, `centreonSyncArchives`, `centreonSyncPlugins`, `centreontrapd`, `centreontrapdforward`, `changeRrdDsName.pl`, `email_status.pl`, `logAnalyserBroker` |
| Shell    | `registerServerTopology.sh` (reads `registerServerTopologyTemplate`), `writeEngineSecrets.sh`: shipped in the poller package                                                                                                           |

`centreon-translations.php` is a build tool, not packaged: CI runs it (`.github/scripts/translation/build-translations.sh`).
