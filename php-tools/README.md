# php-tools

The quality tools of the Centreon Web backend: PHPStan, Rector, PHP CS Fixer and deptrac, with the custom rules
that check Centreon conventions. This file lists what each custom rule checks and where, and links the document that
states the convention when one exists.

## Scopes

Each scope has its own configuration in `centreon/` and runs with its own composer script from `centreon/`.

| Scope       | PHPStan paths                                           | PHPStan (baseline beside it)         | Rector, PHP CS Fixer                            | Script                                      |
| ----------- | ------------------------------------------------------- | ------------------------------------ | ----------------------------------------------- | ------------------------------------------- |
| `new`       | `src/App`, `src/Adaptation`, `migrations`, `config.new` | `phpstan.new.neon`                   | `rector.new.php`, `.php-cs-fixer.new.php`       | `stan:new:src`, `rector:new`, `cs:new`      |
| `new.test`  | `tests/php/App`                                         | `phpstan.new.test.neon`              | as `new`                                        | `stan:new:test`                             |
| `core`      | `src/Core`                                              | `phpstan.core.neon`                  | `rector.core.php`, `.php-cs-fixer.core.php`     | `stan:core:src`, `rector:core`, `cs:core`   |
| `core.test` | `tests/php/Core`, `tests/php/Adaptation`                | `phpstan.core.test.neon`             | as `core`; `tests/php/Adaptation` as `new`      | `stan:core:test`                            |
| `legacy`    | `src` outside the above, `www`, the legacy tests        | `phpstan.legacy.{src,www,test}.neon` | `rector.legacy.php`, `.php-cs-fixer.legacy.php` | `stan:legacy`, `rector:legacy`, `cs:legacy` |

- Every PHPStan configuration includes [`phpstan/config/common.neon`](phpstan/config/common.neon): a rule registered
  there applies to every scope (`all` below).
- `centreon-awie`, `centreon-dsm` and `centreon-open-tickets` include `common.neon` and the php-tools Rector and PHP
  CS Fixer rule sets: `all` covers them too, and `Php82MbStrFunctionsFixer` also runs on `centreon-open-tickets/src`.
- Rector and PHP CS Fixer read their rule sets from `rector/config/` and `php-cs-fixer/config/`: `base.strict.php`
  for `new` (and `core` for PHP CS Fixer), `base.unstrict.php` for the rest. Their paths are in
  `centreon/rector.conf.php` and `centreon/.php-cs-fixer.conf.php`.
- deptrac (`composer dep:new`): `deptrac_bc.yaml` checks the dependencies between `src/App` contexts,
  `deptrac_hexa.yaml` those between `src/App` layers.
- A baseline holds the existing violations of a rule until the code is fixed; when a new finding may join it:
  [testing.md § Rules](../centreon/doc/php/guide/testing.md#rules).

## Custom rules

Identifier "none": the PHPStan rule reports a `[CENTREON-RULE]: (<Rule>)` message instead of an identifier.
"Documented in" —: the tool checks the rule alone, no document restates it.

### PHPStan

| Rule                                            | Identifier                             | Scopes                 | Checks that                                                                                                          | Documented in                                                                                                                  |
| ----------------------------------------------- | -------------------------------------- | ---------------------- | -------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------ |
| `CommandHandlerCannotUseCommandBus`             | `command.handler.bus`                  | `new`                  | a command handler does not inject the command bus                                                                    | —                                                                                                                              |
| `CurrentTimeFromClockRule`                      | `clock.now`                            | `new`                  | the current time is read from `ClockInterface`                                                                       | [ADR-0071](../centreon/doc/php/adr/0071-apip-read-the-current-time-from-the-clock.md)                                          |
| `DomainCallNamespacesCustomRule`                | none                                   | `core`                 | a Domain class uses nothing from Application or Infrastructure                                                       | —                                                                                                                              |
| `EnumAreSuffixedRule`                           | `enum.suffix`                          | `core`, `new`          | an enum name ends with `Enum`                                                                                        | —                                                                                                                              |
| `FinalClassCustomRule`                          | none                                   | `core`                 | a use case, request, response or controller is final                                                                 | —                                                                                                                              |
| `ForbiddenNamespaceRule`                        | `namespace.forbidden`                  | `core.test`            | a test does not use `Centreon\Test\Mock`                                                                             | [testing.md § Doubles](../centreon/doc/php/guide/testing.md#doubles)                                                           |
| `InterfaceSuffixRule`                           | `interface.suffix`                     | `core`, `new`          | an interface name ends with `Interface` (not `*able`, `*Criteria`); a `src/App` Domain repository interface must not | [src/App § Layers](../centreon/src/App/ARCHITECTURE.md#layers)                                                                 |
| `LoggerOnlyInInfrastructureRule`                | `logger.layer`                         | `new`                  | an Application, Domain or repository class depends on no logger                                                      | [logging.md § Rules](../centreon/doc/php/guide/logging.md#rules)                                                               |
| `MarkedClassesAreFinalRule`                     | `final.class`                          | `new`                  | handlers, processors, transformers, reversers, voters and resources are final                                        | —                                                                                                                              |
| `MarkedClassesAreOnlyInvokableRule`             | `invokable.extra`, `invokable.missing` | `new`                  | a handler exposes only `__construct()` and `__invoke()`                                                              | —                                                                                                                              |
| `MarkedClassesHaveTestRule`                     | `test.class`                           | `new`                  | a handler, processor or DBAL repository has its test class                                                           | [testing.md § Rules](../centreon/doc/php/guide/testing.md#rules)                                                               |
| `NoErrorSuppressionRule`                        | `errorSuppression.forbidden`           | all                    | no error is silenced with `@`                                                                                        | —                                                                                                                              |
| `NoInlinePhpstanIgnoreRule`                     | `phpstanIgnore.inline`                 | all                    | no finding is ignored inline                                                                                         | [testing.md § Rules](../centreon/doc/php/guide/testing.md#rules)                                                               |
| `PortsInServiceFoldersRule`                     | `port.placement`                       | `new`                  | a `Domain/Service` port uses a Domain type, `Application/Service` holds no port                                      | [ADR-0056](../centreon/doc/php/adr/0056-apip-keep-only-domain-typed-ports-and-business-rules-in-domain-service.md)             |
| `RepositoryFetchNamingRule`                     | `repository.fetchName`                 | `core`, `new`          | a `get*` repository method does not return null; no fetch is named `load*`, `fetch*`, `retrieve*` or `resolve*`      | [src/Core § Rules](../centreon/src/Core/ARCHITECTURE.md#rules), [src/App § Layers](../centreon/src/App/ARCHITECTURE.md#layers) |
| `RepositoryImplementsInterfaceCustomRule`       | none                                   | `core`                 | a repository that implements interfaces implements one from Application                                              | [src/Core § Request flow](../centreon/src/Core/ARCHITECTURE.md#request-flow)                                                   |
| `RepositoryInterfaceNameCustomRule`             | none                                   | `core`                 | a repository that implements interfaces implements a `Read*RepositoryInterface` or `Write*RepositoryInterface`       | [src/Core § Layers](../centreon/src/Core/ARCHITECTURE.md#layers)                                                               |
| `RepositoryNameCustomRule`                      | none                                   | `core`                 | a class named `*Repository*` ends with `Repository`                                                                  | [src/Core § Layers](../centreon/src/Core/ARCHITECTURE.md#layers)                                                               |
| `RepositoryNameValidationByInterfaceCustomRule` | none                                   | `core`                 | a repository name contains the name of one of its interfaces                                                         | [src/Core § Request flow](../centreon/src/Core/ARCHITECTURE.md#request-flow)                                                   |
| `SetOfObjectsIsACollectionRule`                 | `collection.return`                    | `new`                  | a method that returns several objects returns a `Collection`, not an array                                           | —                                                                                                                              |
| `StringBackquotesCustomRule`                    | none                                   | `core`                 | the `:db` and `:dbstg` placeholders are backquoted                                                                   | —                                                                                                                              |
| `TestClassIsNotSplitByPlatformRule`             | `test.platformSplit`                   | `new.test`             | the Cloud and on-premise cases of a block share one test file                                                        | [testing.md § Rules](../centreon/doc/php/guide/testing.md#rules)                                                               |
| `TransformerImplementsInterfaceRule`            | `transformer.interface`                | `new`                  | a `*Transformer` implements `TransformerInterface`                                                                   | [ADR-0004](../centreon/doc/php/adr/0004-apip-transformers-are-dedicated-classes.md)                                            |
| `TransformerNamedAfterOutputRule`               | `transformer.name`                     | `new`                  | a transformer is named after the object it outputs                                                                   | [src/App § Layers](../centreon/src/App/ARCHITECTURE.md#layers)                                                                 |
| `TransformerWithoutIoRule`                      | `transformer.io`                       | `new`                  | a transformer injects no connection, repository, bus or client                                                       | [ADR-0004](../centreon/doc/php/adr/0004-apip-transformers-are-dedicated-classes.md)                                            |
| `VariableLengthCustomRule`                      | none                                   | all but `legacy` `www` | a variable name has at least 3 characters                                                                            | —                                                                                                                              |

### PHPStan collectors

| Rule              | Identifier | Scopes | Checks that                                                                 | Documented in |
| ----------------- | ---------- | ------ | --------------------------------------------------------------------------- | ------------- |
| `UseUseCollector` | —          | all    | nothing: it collects the `use` imports for `DomainCallNamespacesCustomRule` | —             |

### Rector and PHP CS Fixer

| Rule                         | Identifier | Scopes        | Checks that                                                            | Documented in |
| ---------------------------- | ---------- | ------------- | ---------------------------------------------------------------------- | ------------- |
| `JsonThrowOnErrorFlagRector` | —          | `new`         | a `json_encode()` or `json_decode()` call passes `JSON_THROW_ON_ERROR` | —             |
| `Php82MbStrFunctionsFixer`   | —          | `core`, `new` | a string function uses its `mb_*` form, capped at the PHP 8.2 set      | —             |

### Not registered

| Rule                 | Identifier    | Scopes | Checks that                                 | Documented in                                                                                                                                                                    |
| -------------------- | ------------- | ------ | ------------------------------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `EnumIsBackedRule`   | `enum.backed` | none   | an enum is backed by its business value     | [ADR-0044](../centreon/doc/php/adr/0044-apip-back-every-enum-with-a-business-value.md)                                                                                           |
| `TestUsesNoMockRule` | `test.mock`   | none   | a test uses a hand-written fake, not a mock | [testing.md § Doubles](../centreon/doc/php/guide/testing.md#doubles); registered once [MON-219850](https://centreon.atlassian.net/browse/MON-219850) replaces the existing mocks |

## Add a rule

1. Put the class in the folder of its tool (`phpstan/src/CustomRules/<Family>/`, `rector/src/Rule/`,
   `php-cs-fixer/src/`), with a PHPStan identifier for a PHPStan rule.
2. Test it under `phpstan/tests/` or `rector/tests/`, with a fixture of the reported and the accepted cases (PHP CS
   Fixer has no test suite).
3. Register a PHPStan rule in the `phpstan.<scope>.neon` of each scope it applies to, or in `common.neon`, with the
   existing violations in that scope's baseline; a Rector rule in `rector/config/base.strict.php` or
   `rules.unstrict.php`; a fixer in `php-cs-fixer/config/base.strict.php` or `base.unstrict.php`.
4. Add its row to the tables above, with the document that states the convention: `composer test` fails on a rule
   missing from this file.

Run `composer ci` in `php-tools/` before a pull request: Rector, PHP CS Fixer, PHPStan and the tests.
