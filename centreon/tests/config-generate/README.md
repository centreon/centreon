# Configuration generation dataset

A reproducible dataset for the configuration export (`www/class/config-generate`): it is loaded into a database that holds no other object in its id ranges, the code generates the Engine and Broker files of its poller, and, on a pull request, the code of the target branch generates them too. Both must give the same objects: any difference is a behavior change.

## Dataset S

`dataset-S.sql`: 2,500 hosts and 25,050 services on poller 1, with every object the generation links to a host or a service: host and service templates on several levels, macros (passwords included), parent chains (half of them with parents of higher ids), host groups with parent groups, host and service categories and severities, service groups, services linked by host group, contacts and contact groups, escalations and dependencies. Its header gives the id ranges. Large enough for the CI to show the time, memory and SQL differences of the generation, short enough to run on every pull request.

The central poller (id 1), its Engine and Broker configuration, and the commands, time periods and macros it uses come from the installer files (`www/install`), loaded when the poller is missing, with fixed values for the installer macros.

## Files

| File            | Content                                                                                    |
| --------------- | ------------------------------------------------------------------------------------------ |
| `dataset-S.sql` | The dataset. No randomness: the same objects at every load                                 |
| `qualify.php`   | `load` the dataset, run the `scenarios`                                                    |
| `generate.php`  | Generates the poller with the code of a Centreon root, and prints its time, memory and SQL |

## Running the scenarios

The database must hold no object in the dataset id ranges, for example a schema created by `tests/php/integration-bootstrap.php`, nothing else may use it (the SQL statements are read from the global counter of the server), and `/etc/centreon-engine/engine-context.json` must exist (the generation reads the Engine encryption keys from it).

```shell
php tests/config-generate/qualify.php scenarios S    # exit 0: every check passed, 1: a check failed, 2: an error
```

`scenarios` removes any previous dataset and its `index_data` rows, loads `dataset-S.sql`, and generates the poller twice with the code of this repository: both generations must succeed and give the same objects. It prints the time, the PHP peak memory and the SQL statements of each, as plain text, and appends them in Markdown to the GitHub job summary when `$GITHUB_STEP_SUMMARY` is set.

## Comparing with another branch

```shell
php tests/config-generate/qualify.php scenarios S --baseline /path/to/develop-code --current /path/to/this-code \
  --baseline-ref develop --baseline-commit "$(git rev-parse develop)"
```

A code tree holds what a generation loads from paths relative to its own files (`TREE_ENTRIES` of `qualify.php`): `www`, `src`, `config`, `lib`, `GPL_LIB`, `api`, `bootstrap.php`, `container.php` and `composer.json`. Each code runs from a Centreon root built the same way: copies of its tree, of the configuration files and of the `vendor` directory of this repository, with an autoloader dumped for the root and a cache directory of its own, where its files land; links to the rest of this repository. Both run from such a root: the paths of the files PHP loads take memory, which must not differ between them.

- **Objects.** Each code generates the poller once from an empty `index_data`, as on a new poller. The files are compared object by object. Comments, the order of the objects and of the lines of an object, and the order of the lists Engine does not depend on (`members`, `contacts`, `contact_groups`, `hostgroups`, `servicegroups`, `parents`, tags, and the host and group lists of escalations and dependencies) are ignored; the template lists (`use`) stay ordered. Encrypted values, whose random initialization vector differs at every generation, are masked, and the path of the root is replaced. A file of one branch only, or an object that differs, fails the step: the report shows, for the first differing objects of each file, their name and the lines that differ. A change of order only is reported, without failing.
- **Measures.** Each code then generates the poller 3 times, alternately, so that both meet the same database and machine conditions; the median is kept. The step fails when this branch sends more than 5 % more SQL statements, uses more than 5 % more PHP memory, or is more than 20 % slower. The SQL statements and the PHP memory (`memory_get_peak_usage()`) do not depend on the machine: their margin only absorbs the code a pull request adds. The time does: its margin absorbs the variations of a shared runner. The time of the first generation, from an empty `index_data`, is shown without being checked.
- `--baseline-ref` and `--baseline-commit` are optional: they name the branch and the commit the baseline comes from, in the report.
- Every measured run is printed on stderr, one line per round with both codes.

The composer packages are the ones of this repository for both codes: a pull request that changes them is measured with its own packages on both sides.

## In CI

The "Check configuration generation on dataset S" step of the `backend-integration-test` job (`.github/workflows/web.yml`) runs `.github/scripts/test/config-generate-ci.sh`, after the PHPUnit integration suites, whose bootstrap creates the schema, and after the ACL check, whose dataset uses other ids and another poller. The script writes `/etc/centreon-engine/engine-context.json` with keys drawn for the run.

On a pull request, the script extracts the code of the target branch and of the pull request (`git archive`) and passes them with `--baseline` and `--current`: a pull request that changes the generated configuration, or makes the generation slower, heavier or send more SQL statements, fails. On a push, without a target branch, only the two generations of this branch run.

The report is in the log of the step, as plain text, and in the summary of the workflow run, under the `backend-integration-test` job, as rendered tables. The log ends with the link to that summary.

## When a change is intended

The check proves that the generated configuration does not change, not that it is right. A pull request meant to change it (a new field, a fixed value) fails on the objects it changes: the report lists them, for the reviewers to check that they are the intended ones.
