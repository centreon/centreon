# php-tools

The quality tools of the Centreon Web backend: PHPStan, Rector, PHP CS Fixer and deptrac, with the custom rules
that check Centreon conventions. This file lists what each custom rule checks and where; the convention itself is
stated in the linked document, not here.

## Scopes

Each scope has its own configuration in `centreon/` and runs with its own composer script from `centreon/`.

| Scope       | Analysed                                                | PHPStan (baseline beside it)         | Rector, PHP CS Fixer                            | Script                                      |
| ----------- | ------------------------------------------------------- | ------------------------------------ | ----------------------------------------------- | ------------------------------------------- |
| `new`       | `src/App`, `src/Adaptation`, `migrations`, `config.new` | `phpstan.new.neon`                   | `rector.new.php`, `.php-cs-fixer.new.php`       | `stan:new:src`, `rector:new`, `cs:new`      |
| `new.test`  | `tests/php/App`                                         | `phpstan.new.test.neon`              | as `new`                                        | `stan:new:test`                             |
| `core`      | `src/Core`                                              | `phpstan.core.neon`                  | `rector.core.php`, `.php-cs-fixer.core.php`     | `stan:core:src`, `rector:core`, `cs:core`   |
| `core.test` | `tests/php/Core`, `tests/php/Adaptation`                | `phpstan.core.test.neon`             | as `core`                                       | `stan:core:test`                            |
| `legacy`    | `src` outside the above, `www`, the legacy tests        | `phpstan.legacy.{src,www,test}.neon` | `rector.legacy.php`, `.php-cs-fixer.legacy.php` | `stan:legacy`, `rector:legacy`, `cs:legacy` |

- Every PHPStan configuration includes [`phpstan/config/common.neon`](phpstan/config/common.neon): a rule registered
  there applies to every scope (`all` below).
- Rector and PHP CS Fixer read their rule sets from `rector/config/` and `php-cs-fixer/config/`: `base.strict.php`
  for `new` (and `core` for PHP CS Fixer), `base.unstrict.php` for the rest. Their paths are in
  `centreon/rector.conf.php` and `centreon/.php-cs-fixer.conf.php`.
- deptrac (`composer dep:new`): `deptrac_bc.yaml` checks the dependencies between `src/App` contexts,
  `deptrac_hexa.yaml` those between `src/App` layers.
- A baseline holds the existing violations of a rule until the code is fixed; a new finding is fixed, never
  baselined without a reason in the pull request.

## Custom rules

Identifier "none": the rule reports a `[CENTREON-RULE]: (<Rule>)` message instead of a PHPStan identifier.

### PHPStan

| Rule                                            | Identifier                             | Scopes                 | Checks that                                                                     | Documented in                                                                                                                  |
| ----------------------------------------------- | -------------------------------------- | ---------------------- | ------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------ |
| `CommandHandlerCannotUseCommandBus`             | `command.handler.bus`                  | `new`                  | a command handler does not inject the command bus                               | none                                                                                                                           |
| `CurrentTimeFromClockRule`                      | `clock.now`                            | `new`                  | the current time is read from `ClockInterface`                                  | [ADR-0071](../centreon/doc/php/adr/0071-apip-read-the-current-time-from-the-clock.md)                                          |
| `DomainCallNamespacesCustomRule`                | none                                   | `core`                 | a Domain class uses nothing from Application or Infrastructure                  | none                                                                                                                           |
| `EnumAreSuffixedRule`                           | `enum.suffix`                          | `core`, `new`          | an enum name ends with `Enum`                                                   | none                                                                                                                           |
| `FinalClassCustomRule`                          | none                                   | `core`                 | a use case, request, response or controller is final                            | none                                                                                                                           |
| `ForbiddenNamespaceRule`                        | `namespace.forbidden`                  | `core.test`            | a test does not use `Centreon\Test\Mock`                                        | [testing.md § Doubles](../centreon/doc/php/guide/testing.md#doubles)                                                           |
| `InterfaceSuffixRule`                           | `interface.suffix`                     | `core`, `new`          | an interface name ends with `Interface`, except a `src/App` Domain repository   | none                                                                                                                           |
| `LoggerOnlyInInfrastructureRule`                | `logger.layer`                         | `new`                  | an Application, Domain or repository class depends on no logger                 | [logging.md § Rules](../centreon/doc/php/guide/logging.md#rules)                                                               |
| `MarkedClassesAreFinalRule`                     | `final.class`                          | `new`                  | handlers, processors, transformers, voters and resources are final              | none                                                                                                                           |
| `MarkedClassesAreOnlyInvokableRule`             | `invokable.extra`, `invokable.missing` | `new`                  | a handler exposes only `__construct()` and `__invoke()`                         | none                                                                                                                           |
| `MarkedClassesHaveTestRule`                     | `test.class`                           | `new`                  | a handler, processor or DBAL repository has its test class                      | [testing.md § Rules](../centreon/doc/php/guide/testing.md#rules)                                                               |
| `NoErrorSuppressionRule`                        | `errorSuppression.forbidden`           | all                    | no error is silenced with `@`                                                   | none                                                                                                                           |
| `NoInlinePhpstanIgnoreRule`                     | `phpstanIgnore.inline`                 | all                    | no finding is ignored inline                                                    | [testing.md § Rules](../centreon/doc/php/guide/testing.md#rules)                                                               |
| `PortsInServiceFoldersRule`                     | `port.placement`                       | `new`                  | a `Domain/Service` port uses a Domain type, `Application/Service` holds no port | [ADR-0056](../centreon/doc/php/adr/0056-apip-keep-only-domain-typed-ports-and-business-rules-in-domain-service.md)             |
| `RepositoryFetchNamingRule`                     | `repository.fetchName`                 | `core`, `new`          | a nullable fetch is named `find*`, a fetch that must find `get*`                | [src/Core § Rules](../centreon/src/Core/ARCHITECTURE.md#rules), [src/App § Layers](../centreon/src/App/ARCHITECTURE.md#layers) |
| `RepositoryImplementsInterfaceCustomRule`       | none                                   | `core`                 | a repository implements an Application interface                                | [src/Core § Request flow](../centreon/src/Core/ARCHITECTURE.md#request-flow)                                                   |
| `RepositoryInterfaceNameCustomRule`             | none                                   | `core`                 | a repository interface is named `Read*` or `Write*RepositoryInterface`          | [src/Core § Layers](../centreon/src/Core/ARCHITECTURE.md#layers)                                                               |
| `RepositoryNameCustomRule`                      | none                                   | `core`                 | a repository name starts with its storage prefix and ends with `Repository`     | [src/Core § Layers](../centreon/src/Core/ARCHITECTURE.md#layers)                                                               |
| `RepositoryNameValidationByInterfaceCustomRule` | none                                   | `core`                 | a repository is named after its interface, with the storage prefix              | [src/Core § Request flow](../centreon/src/Core/ARCHITECTURE.md#request-flow)                                                   |
| `SetOfObjectsIsACollectionRule`                 | `collection.return`                    | `new`                  | a method returning a set of objects returns a `Collection`                      | [src/Core § Rules](../centreon/src/Core/ARCHITECTURE.md#rules)                                                                 |
| `StringBackquotesCustomRule`                    | none                                   | `core`                 | the `:db` and `:dbstg` placeholders are backquoted                              | none                                                                                                                           |
| `TestClassIsNotSplitByPlatformRule`             | `test.platformSplit`                   | `new.test`             | the Cloud and on-premise cases of a block share one test file                   | [testing.md § Rules](../centreon/doc/php/guide/testing.md#rules)                                                               |
| `TransformerImplementsInterfaceRule`            | `transformer.interface`                | `new`                  | a `*Transformer` implements `TransformerInterface`                              | [ADR-0004](../centreon/doc/php/adr/0004-apip-transformers-are-dedicated-classes.md)                                            |
| `TransformerNamedAfterOutputRule`               | `transformer.name`                     | `new`                  | a transformer is named after the object it outputs                              | [src/App § Layers](../centreon/src/App/ARCHITECTURE.md#layers)                                                                 |
| `TransformerWithoutIoRule`                      | `transformer.io`                       | `new`                  | a transformer injects no connection, repository, bus or client                  | [ADR-0004](../centreon/doc/php/adr/0004-apip-transformers-are-dedicated-classes.md)                                            |
| `VariableLengthCustomRule`                      | none                                   | all but `legacy` `www` | a variable name has at least 3 characters                                       | none                                                                                                                           |

### PHPStan collectors

| Rule                  | Identifier | Scopes | Checks that                                                                 | Documented in |
| --------------------- | ---------- | ------ | --------------------------------------------------------------------------- | ------------- |
| `MethodCallCollector` | none       | all    | nothing: it collects use case method calls and no rule reads them           | none          |
| `UseUseCollector`     | none       | all    | nothing: it collects the `use` imports for `DomainCallNamespacesCustomRule` | none          |

### Rector and PHP CS Fixer

| Rule                         | Identifier | Scopes        | Checks that                                                            | Documented in                                                  |
| ---------------------------- | ---------- | ------------- | ---------------------------------------------------------------------- | -------------------------------------------------------------- |
| `JsonThrowOnErrorFlagRector` | none       | `new`         | a `json_encode()` or `json_decode()` call passes `JSON_THROW_ON_ERROR` | [src/Core § Rules](../centreon/src/Core/ARCHITECTURE.md#rules) |
| `Php82MbStrFunctionsFixer`   | none       | `core`, `new` | a string function uses its `mb_*` form, capped at the PHP 8.2 set      | none                                                           |

### Not registered

| Rule                 | Identifier    | Scopes | Checks that                                 | Documented in                                                                                                                                                                                    |
| -------------------- | ------------- | ------ | ------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| `EnumIsBackedRule`   | `enum.backed` | none   | an enum is backed by its business value     | [ADR-0044](../centreon/doc/php/adr/0044-apip-back-every-enum-with-a-business-value.md); registered once [MON-214471](https://centreon.atlassian.net/browse/MON-214471) backs the remaining enums |
| `TestUsesNoMockRule` | `test.mock`   | none   | a test uses a hand-written fake, not a mock | [testing.md § Doubles](../centreon/doc/php/guide/testing.md#doubles); registered once [MON-219850](https://centreon.atlassian.net/browse/MON-219850) replaces the existing mocks                 |

## Add a rule

1. Put the class in the folder of its tool (`phpstan/src/CustomRules/<Family>/`, `rector/src/Rule/`,
   `php-cs-fixer/src/`), with a PHPStan identifier for a PHPStan rule.
2. Test it under `phpstan/tests/` or `rector/tests/`, with a fixture of the reported and the accepted cases.
3. Register it in the configuration of each scope it applies to; existing violations go to that scope's baseline.
4. Add its row to the tables above, with the document that states the convention: `composer test` fails on a rule
   missing from this file.

Run `composer ci` in `php-tools/` before a pull request: Rector, PHP CS Fixer, PHPStan and the tests.
