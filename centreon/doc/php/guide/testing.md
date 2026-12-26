# Testing

How to write a backend test: which framework, where it goes, which double, at which level. How to run the suites: [`tests/php/README.md`](../../../tests/php/README.md).

## Rules

- **A new test file is a PHPUnit `TestCase` class**, never a Pest file. An existing Pest file in `tests/php/Core` or legacy may take a new case in place. Not yet enforced by a tool.
- **Every `src/App` building block has its own unit test**: value objects, entities, aggregates, enums that carry behaviour, criteria, transformers, `*Input` DTOs that declare constraints, handlers, services, factories, voters, validators. Only behaviourless code is exempt: a backed enum with no method, a bare `<Agg>Id`, an `*Output` with no logic. A tool checks the test file of command and event handlers, processors and DBAL repositories only.
- **Every `src/Core` or legacy change comes with a test** covering the change, not the whole class, even when the class has none. A pure rename or move needs none. Untestable code: extract the changed logic and test it, or say why in the pull request.
- **Pin each rule once, at the lowest level that can prove it.** An integration or API test proves only what a unit test cannot see: the SQL against the real schema, the wiring, the HTTP round trip.
- **A `src/App` write endpoint test reads the result back through the API** (`GET`), never through SQL: it pins the output the client sees. SQL only for what no endpoint exposes, such as the activity log or the real-time ACL rows.
- **In `src/App` tests, assert with PHPUnit** (`self::assertSame()`, `self::expectException()`), never with `Assert::*`, which may only narrow a type for PHPStan: a failing `Assert::*` reads as a crash, with no expected and actual values.
- **A Cloud / on-premise difference** is tested in the block's own test file, forcing the platform per case.
- **A PHPStan finding is fixed, or goes to the configuration's baseline** (`phpstan*.baseline.neon`), justified in the pull request like any exception to a rule. Never an `ignoreErrors` entry in a `phpstan.<scope>.neon` configuration file.
- **PHPStan checks test files with rules of their own**, registered in [`phpstan.new.test.neon`](../../../phpstan.new.test.neon) (`src/App`) and [`phpstan.core.test.neon`](../../../phpstan.core.test.neon) (`src/Core`).

## Placement

- `tests/php/` mirrors `src/`, in the `Tests\` namespace: `src/App/<Context>/Domain/Foo.php` → `tests/php/App/<Context>/Domain/FooTest.php`.
- Tests that need a database sit where the integration suites look: `tests/php/App/<Context>/Infrastructure/` and `tests/php/Core/Integration/`. The other suites run without one.

## Doubles

- **Replace a dependency with a hand-written fake** that implements its interface, in a `Double/` folder. A mock pins the calls made rather than the behaviour, and breaks on every refactor.
  - `src/App`: `tests/php/App/<Context>/Infrastructure/Double/`; shared by several contexts: [`tests/php/App/Shared/Double/`](../../../tests/php/App/Shared/Double/); kernel or file system: [`tests/php/App/Double/`](../../../tests/php/App/Double/).
  - `src/Core` and legacy: a `Double/` folder next to the tests of the context.
- **A spy** only where the call is the behaviour, such as a message sent to a bus: [`CommandBusSpy`](../../../tests/php/App/Shared/Double/CommandBusSpy.php).
- **A PHPUnit mock** only when a fake is impossible (a dependency typed as a concrete class), justified in the pull request. Not yet enforced by a tool.
- **`tests/php/mock`** (`Centreon\Test\Mock\`): last resort in a legacy test.

## Which test proves what

| Zone       | Unit test                                        | Against the database or HTTP                                                                                                                                                                                     |
| ---------- | ------------------------------------------------ | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `src/App`  | Every building block, handlers with fakes        | A `Dbal*Repository`: kernel test against the real schema. A processor or provider: its endpoint, on [`ApiTestCase`](../../../tests/php/App/Shared/ApiTestCase.php), one happy path then one case per status code |
| `src/Core` | The logic of the change                          | A query reachable from an endpoint: [`CoreApiTestCase`](../../../tests/php/Core/Integration/CoreApiTestCase.php)                                                                                                 |
| Legacy     | The change, or the logic extracted from a script | —                                                                                                                                                                                                                |

A Bruno API test only covers what shows on a deployed platform alone, such as a chain of endpoints or a dependency the integration tests replace; see [`tests/api/README.md`](../../../tests/api/README.md).
