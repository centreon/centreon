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

namespace App\PlatformStatus\Infrastructure\ApiPlatform\State\Databases;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\PlatformStatus\Domain\Model\Databases\Database;
use App\PlatformStatus\Domain\Model\Databases\DatabaseServer;
use App\PlatformStatus\Domain\Model\Databases\DatabaseTable;
use App\PlatformStatus\Domain\Model\Databases\PartitionedTable;
use App\PlatformStatus\Domain\Model\Databases\TablePartition;
use App\PlatformStatus\Domain\Repository\DatabaseRepository;
use App\PlatformStatus\Infrastructure\ApiPlatform\Resource\Databases\DatabaseOutput;
use App\PlatformStatus\Infrastructure\ApiPlatform\Resource\Databases\DatabaseServerOutput;
use App\PlatformStatus\Infrastructure\ApiPlatform\Resource\Databases\DatabasesResource;
use App\PlatformStatus\Infrastructure\ApiPlatform\Resource\Databases\DatabaseTableOutput;
use App\PlatformStatus\Infrastructure\ApiPlatform\Resource\Databases\PartitionedTableOutput;
use App\PlatformStatus\Infrastructure\ApiPlatform\Resource\Databases\TablePartitionOutput;
use Psr\Clock\ClockInterface;

/**
 * @implements ProviderInterface<DatabasesResource>
 */
final readonly class GetDatabasesProvider implements ProviderInterface
{
    public function __construct(
        private DatabaseRepository $repository,
        private ClockInterface $clock,
    ) {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): DatabasesResource
    {
        return new DatabasesResource(
            servers: array_values(array_map($this->server(...), $this->repository->findServers()->toArray())),
            databases: array_values(array_map($this->database(...), $this->repository->findDatabases()->toArray())),
            partitionedTables: array_values(array_map($this->partitionedTable(...), $this->repository->findPartitionedTables()->toArray())),
        );
    }

    private function server(DatabaseServer $server): DatabaseServerOutput
    {
        return new DatabaseServerOutput(
            roles: $server->roles,
            engine: $server->engine,
            version: $server->version,
            startedAt: $server->startedAt,
            connectionCount: $server->connectionCount,
            highestConnectionCount: $server->highestConnectionCount,
            maxConnectionCount: $server->maxConnectionCount,
            memorySize: $server->memorySize,
            memoryHitRate: $server->memoryHitRate,
        );
    }

    private function database(Database $database): DatabaseOutput
    {
        return new DatabaseOutput($database->role, $database->name, array_values(array_map(
            static fn (DatabaseTable $table): DatabaseTableOutput => new DatabaseTableOutput(
                name: $table->name,
                rowCount: $table->rowCount,
                dataSize: $table->dataSize,
                indexSize: $table->indexSize,
                freeSize: $table->freeSize,
            ),
            $database->tables->toArray(),
        )));
    }

    private function partitionedTable(PartitionedTable $table): PartitionedTableOutput
    {
        $now = $this->clock->now();

        return new PartitionedTableOutput(
            name: $table->name,
            state: $table->state($now),
            isCleaningLate: $table->isCleaningLate($now),
            retentionInDays: $table->retentionInDays,
            preparedUntil: $table->preparedUntil(),
            partitions: array_values(array_map(
                static fn (TablePartition $partition): TablePartitionOutput => new TablePartitionOutput(
                    name: $partition->name,
                    endsAt: $partition->endsAt,
                    rowCount: $partition->rowCount,
                    dataSize: $partition->dataSize,
                    indexSize: $partition->indexSize,
                ),
                $table->partitions->toArray(),
            )),
        );
    }
}
