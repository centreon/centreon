# Database access outside `src/App` — examples

This page shows how to apply the database records outside `src/App`, with a fictitious `gadget` table. In every scope, values are bound, identifiers come from an allowlist and `LIKE` patterns are escaped ([rule](../../../ARCHITECTURE.md#rules)).

## 1. Core repository

A new `src/Core` repository extends `DatabaseRepository` ([rule](../../../src/Core/ARCHITECTURE.md#rules)) and reaches the database through `ConnectionInterface` ([ADR-0027](../adr/0027-core-reach-the-database-from-src-core-through-connection-interface.md)), as `$this->connection`. In an `AbstractRepositoryRDB` or `AbstractRepositoryDRB` repository, the connection is `$this->db`, which implements `ConnectionInterface` too.

- Build the statement with `createQueryBuilder()` and its conditions with the `ExpressionBuilderInterface` (`$queryBuilder->expr()`).
- Pass each value as a typed `QueryParameter` (`int()`, `string()`, `bool()`, `null()`, `largeObject()`) in a `QueryParameters` collection; `BatchInsertParameters` for `batchInsert()`.
- Bind a `TINYINT` or `BOOLEAN` flag with `QueryParameter::bool()`, an `ENUM('0','1')` flag with `QueryParameter::string()` (`$flag ? '1' : '0'`): an integer bound to an `ENUM` is read as an index.
- Return before the query when an `IN` list is empty: `IN ()` is invalid SQL.

Real repositories show the common queries:

- One row by id: [`DbReadContactTemplateRepository`](../../../src/Core/Contact/Infrastructure/Repository/DbReadContactTemplateRepository.php).
- A write: [`DbWriteAgentConfigurationRepository`](../../../src/Core/AgentConfiguration/Infrastructure/Repository/DbWriteAgentConfigurationRepository.php).
- An `IN` list, through `SqlMultipleBindTrait::createMultipleBindParameters()`: [`DbReadImageFolderRepository`](../../../src/Core/Media/Infrastructure/Repository/DbReadImageFolderRepository.php).

## 2. Legacy code

A legacy function or class takes a `ConnectionInterface`, such as `$pearDB` or a `centstorage` `CentreonDB` ([ADR-0028](../adr/0028-legacy-reach-the-database-from-legacy-code-through-connection-interface.md)), and builds and binds its queries as in [§1](#1-core-repository). A new legacy repository file extends `DatabaseRepository` ([rule](../../../www/ARCHITECTURE.md#rules)).

```php
// SELECT one value
function findGadgetName(ConnectionInterface $connection, int $gadgetId): ?string
{
    $queryBuilder = $connection->createQueryBuilder();
    $query = $queryBuilder->select('g.name')
        ->from('gadget', 'g')
        ->where($queryBuilder->expr()->equal('g.id', ':gadgetId'))
        ->getQuery();

    $name = $connection->fetchOne($query, QueryParameters::create([QueryParameter::int('gadgetId', $gadgetId)]));

    return $name === false ? null : (string) $name;
}

$name = findGadgetName($pearDB, $gadgetId);
```

- An `IN` list uses `SqlMultipleBindTrait::createMultipleBindParameters()` in a class, or, in a `www/` function, the `createMultipleBindParameters()` function of `www/include/common/sqlCommonFunction.php`, which is not autoloaded (`require_once` it), as in [`centreonACL.class.php`](../../../www/class/centreonACL.class.php).
- A `LIKE` is escaped as in [§1](#1-core-repository), on `$pearDB`.

## 3. Repository failure

The repository wraps the caught infrastructure exception in a `Core\Common\Domain\Exception\RepositoryException` ([ADR-0029](../adr/0029-core-make-src-core-repositories-throw-repository-exception.md) for `src/Core`, [ADR-0030](../adr/0030-legacy-make-legacy-repositories-throw-repository-exception.md) for legacy code), with its business message, context and `previous`; a new method throws this one, under an alias when the class already imports the deprecated `Centreon\Domain\Repository\RepositoryException`, which its existing methods keep throwing. A method that writes a [secret](../glossary.md#secret) drops `previous` and uses a generic message ([ADR-0048](../adr/0048-core-drop-the-driver-exception-when-a-repository-write-of-a-secret-fails.md), [ADR-0049](../adr/0049-legacy-drop-the-driver-exception-when-a-repository-write-of-a-secret-fails.md)).

```php
try {
    $queryBuilder = $this->connection->createQueryBuilder();
    $query = $queryBuilder->delete('`:db`.`gadget`')
        ->where($queryBuilder->expr()->equal('id', ':gadgetId'))
        ->getQuery();

    $this->connection->delete(
        $this->translateDbName($query),
        QueryParameters::create([QueryParameter::int('gadgetId', $gadgetId)]),
    );
} catch (QueryBuilderException|CollectionException|ValueObjectException|ConnectionException $exception) {
    throw new RepositoryException(
        message: 'Error while deleting the gadget',
        context: ['gadget_id' => $gadgetId],
        previous: $exception,
    );
}
```

## 4. Transactions

In `src/App`, the command bus owns the transaction ([ADR-0020](../adr/0020-apip-let-the-command-bus-own-the-transaction.md)). Outside it, a function or method opens a transaction only when none is active, because its caller may already hold one:

- Use the `ConnectionInterface` methods `isTransactionActive()`, `startTransaction()`, `commitTransaction()` and `rollBackTransaction()`, even when the file already calls `\PDO`'s `inTransaction()`, `beginTransaction()`, `commit()` or `rollBack()` ([ADR-0027](../adr/0027-core-reach-the-database-from-src-core-through-connection-interface.md), [ADR-0028](../adr/0028-legacy-reach-the-database-from-legacy-code-through-connection-interface.md)).
- Group the statements of one logical change in one transaction.

```php
$ownTransaction = ! $connection->isTransactionActive();
try {
    if ($ownTransaction) { $connection->startTransaction(); }
    // statements of one logical change
    if ($ownTransaction) { $connection->commitTransaction(); }
} catch (\Throwable $exception) {
    if ($ownTransaction && $connection->isTransactionActive()) { $connection->rollBackTransaction(); }
    throw $exception;
}
```

Without the guard, a nested `startTransaction()` behaves differently depending on the connection:

- `CentreonDB` and `DatabaseConnection` extend `\PDO`: they throw a `ConnectionException`.
- `DbalConnectionAdapter`, the autowired `ConnectionInterface`, nests through a savepoint: a rollback in the inner function undoes only its own statements, and the caller's commit still writes the rest.
