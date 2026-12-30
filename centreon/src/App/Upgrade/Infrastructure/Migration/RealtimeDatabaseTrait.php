<?php

/*
 * Copyright 2005 - 2025 Centreon (https://www.centreon.com/)
 *
 * Licensed under the Apache License, Version 2.0 (the "License");
 * you may not use this file except in compliance with the License.
 * You may obtain a copy of the License at
 *
 * https://www.apache.org/licenses/LICENSE-2.0
 *
 * Unless required by applicable law or agreed to in writing, software
 * distributed under the License is distributed on an "AS IS" BASIS,
 * WITHOUT WARRANTIES OR CONDITIONS OF ANY KIND, either express or implied.
 * See the License for the specific language governing permissions and
 * limitations under the License.
 *
 * For more information : contact@centreon.com
 *
 */

declare(strict_types=1);

namespace App\Upgrade\Infrastructure\Migration;

use Webmozart\Assert\Assert;

/**
 * The real-time database, on the server of every set: a module set reaches its tables by qualified names.
 */
trait RealtimeDatabaseTrait
{
    private ?string $realtimeDatabase = null;

    private bool $realtimeDatabaseReachable = false;

    /**
     * @internal set by the engine when it instantiates the migration
     */
    final public function setRealtimeDatabase(string $database): void
    {
        $this->realtimeDatabase = $database;
    }

    /**
     * Its unquoted name, e.g. to read information_schema.
     *
     * @throws \LogicException
     * @throws \InvalidArgumentException
     */
    final protected function realtimeDatabase(): string
    {
        $database = $this->realtimeDatabase ?? throw new \LogicException(sprintf('The migration "%s" was not given the real-time database: only the migration engine runs it.', static::class));

        // A qualified name does not cross servers.
        if (! $this->realtimeDatabaseReachable) {
            $queryBuilder = $this->connection->createQueryBuilder();
            $queryBuilder
                ->select('1')
                ->from('information_schema.SCHEMATA')
                ->where($queryBuilder->expr()->eq('SCHEMA_NAME', $queryBuilder->createNamedParameter($database)));
            Assert::notFalse($queryBuilder->fetchOne(), sprintf(
                'The migration "%s" changes the real-time database "%s", which its connection cannot reach: the real-time and configuration databases must share a server.',
                static::class,
                $database,
            ));
            $this->realtimeDatabaseReachable = true;
        }

        return $database;
    }

    /**
     * The quoted name of one of its tables, qualified with the database.
     *
     * @throws \LogicException
     */
    final protected function realtimeTable(string $table): string
    {
        return $this->connection->quoteSingleIdentifier($this->realtimeDatabase()) . '.' . $this->connection->quoteSingleIdentifier($table);
    }
}
