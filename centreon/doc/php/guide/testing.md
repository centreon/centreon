# Testing

How to write a backend test: which framework, where it goes, which double, at which level. How to run the suites: [`tests/php/README.md`](../../../tests/php/README.md).

## Rules

- **A new test file is a PHPUnit `TestCase` class**, never a Pest file. `tests/php/App` holds no Pest file at all ([ADR-0033](../adr/0033-apip-write-src-app-tests-as-phpunit-classes.md)); elsewhere, an existing Pest file may take a new case in place ([ADR-0034](../adr/0034-core-write-new-src-core-tests-as-phpunit-classes.md), [ADR-0035](../adr/0035-legacy-write-new-legacy-tests-as-phpunit-classes.md)).
- **Every `src/App` building block has its own unit test**: value objects, entities, aggregates, enums that carry behaviour, criteria, transformers, `*Input` DTOs that declare constraints, handlers, services, factories, voters, validators. Only behaviourless code is exempt: a backed enum with no method, a bare `<Agg>Id`, an `*Output` with no logic ([ADR-0018](../adr/0018-apip-unit-test-every-building-block.md)).
- **Every `src/Core` or legacy change comes with a test** covering the change, not the whole class, even when the class has none ([ADR-0031](../adr/0031-core-add-a-test-for-every-src-core-change.md), [ADR-0032](../adr/0032-legacy-add-a-test-for-every-legacy-change.md)). A pure rename or move needs none. Untestable code: extract the changed logic and test it, or say why in the pull request.
- **Pin each rule once, at the lowest level that can prove it.** An integration or API test proves only what a unit test cannot see: the SQL against the real schema, the wiring, the HTTP round trip ([ADR-0018](../adr/0018-apip-unit-test-every-building-block.md)).
- **In `src/App` tests, assert with PHPUnit** (`self::assertSame()`, `self::expectException()`), never with `Assert::*`, which may only narrow a type for PHPStan ([ADR-0046](../adr/0046-apip-assert-behaviour-with-phpunit-in-src-app-tests.md)).
- **A Cloud / on-premise difference** is tested in the block's own test file, forcing the platform per case; no `*CloudTest` or `*OnPremTest` ([ADR-0039](../adr/0039-apip-test-both-platforms-in-the-block-test-file.md)).

## Placement

- `tests/php/` mirrors `src/`, in the `Tests\` namespace: `src/App/<Context>/Domain/Foo.php` → `tests/php/App/<Context>/Domain/FooTest.php`.
- Tests that need a database sit where the integration suites look: `tests/php/App/<Context>/Infrastructure/` and `tests/php/Core/Integration/`. The other suites run without one.

## Doubles

- **Replace a dependency with a hand-written fake** that implements its interface, in a `Double/` folder ([ADR-0036](../adr/0036-apip-use-hand-written-fakes-in-src-app-tests.md), [ADR-0037](../adr/0037-core-use-fakes-in-src-core-tests-and-mocks-only-as-a-last-resort.md), [ADR-0038](../adr/0038-legacy-use-fakes-in-legacy-tests-and-mocks-only-as-a-last-resort.md)):
  - `src/App`: `tests/php/App/<Context>/Infrastructure/Double/`; shared by several contexts: [`tests/php/App/Shared/Double/`](../../../tests/php/App/Shared/Double/); kernel or file system: [`tests/php/App/Double/`](../../../tests/php/App/Double/).
  - `src/Core` and legacy: a `Double/` folder next to the tests of the context.
- **A spy** only where the call is the behaviour, such as a message sent to a bus: [`CommandBusSpy`](../../../tests/php/App/Shared/Double/CommandBusSpy.php).
- **A PHPUnit mock** only when a fake is impossible (a dependency typed as a concrete class), justified in the pull request.
- **`tests/php/mock`** (`Centreon\Test\Mock\`): never in a `src/Core` test; last resort in a legacy test.

## Which test proves what

| Zone       | Unit test                                        | Against the database or HTTP                                                                                                                                                                                     |
| ---------- | ------------------------------------------------ | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `src/App`  | Every building block, handlers with fakes        | A `Dbal*Repository`: kernel test against the real schema. A processor or provider: its endpoint, on [`ApiTestCase`](../../../tests/php/App/Shared/ApiTestCase.php), one happy path then one case per status code |
| `src/Core` | The logic of the change                          | A query reachable from an endpoint: [`CoreApiTestCase`](../../../tests/php/Core/Integration/CoreApiTestCase.php)                                                                                                 |
| Legacy     | The change, or the logic extracted from a script | —                                                                                                                                                                                                                |

A Bruno API test only covers what shows on a deployed platform alone, such as a chain of endpoints ([ADR-0040](../adr/0040-apip-add-bruno-api-tests-only-to-complement-integration-tests.md)); see [`tests/api/README.md`](../../../tests/api/README.md).
