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

namespace Tests\App\PlatformStatus\Infrastructure\Dbal;

use App\PlatformStatus\Domain\Model\Databases\DatabaseRoleEnum;
use App\PlatformStatus\Domain\Model\Databases\DatabaseServer;
use App\PlatformStatus\Domain\Model\Databases\PartitionedTable;
use App\PlatformStatus\Domain\Model\Databases\TablePartition;
use App\PlatformStatus\Infrastructure\Dbal\DatabaseServerTransformer;
use App\PlatformStatus\Infrastructure\Dbal\DatabaseTableTransformer;
use App\PlatformStatus\Infrastructure\Dbal\DbalDatabaseRepository;
use App\PlatformStatus\Infrastructure\Dbal\TablePartitionTransformer;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Platforms\MariaDBPlatform;
use Doctrine\DBAL\Query\QueryBuilder;
use Doctrine\DBAL\Result;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

final class DbalDatabaseRepositoryTest extends TestCase
{
    public function testItReadsThePartitionsOfEachTable(): void
    {
        $tables = $this->findPartitionedTables(preparedDays: '20');

        self::assertSame(['data_bin', 'logs', 'log_archive_host', 'log_archive_service'], array_column($tables, 'name'));
        self::assertSame([365, 31, null, null], array_column($tables, 'retentionInDays'));
        self::assertSame([20, 20, 20, 20], array_column($tables, 'preparedDays'));

        $partitions = [...$tables[0]->partitions];
        self::assertSame(['p20270102', 'pmax'], array_map(static fn (TablePartition $partition): string => $partition->name, $partitions));
        self::assertSame(1798844400, $partitions[0]->endsAt?->getTimestamp());
        self::assertNull($partitions[1]->endsAt);
        self::assertSame([12, 4096, 0], [$partitions[0]->rowCount, $partitions[0]->dataSize, $partitions[0]->indexSize]);
        self::assertCount(0, $tables[1]->partitions);
    }

    /**
     * @return iterable<string, array{string|false, int}>
     */
    public static function providePreparedDays(): iterable
    {
        yield 'without the setting' => [false, 10];

        yield 'with an empty setting' => ['', 10];

        yield 'with no day ahead' => ['0', 0];
    }

    #[DataProvider('providePreparedDays')]
    public function testItKnowsHowManyDaysAreToBeReady(string|false $setting, int $expected): void
    {
        self::assertSame($expected, $this->findPartitionedTables($setting)[0]->preparedDays);
    }

    public function testItGivesOneServerWhenItHoldsBothDatabases(): void
    {
        $servers = $this->findServers(configurationHost: 'db', monitoringHost: 'db');

        self::assertCount(1, $servers);
        self::assertSame([DatabaseRoleEnum::Configuration, DatabaseRoleEnum::Monitoring], $servers[0]->roles);
        self::assertSame('MariaDB', $servers[0]->engine);
        self::assertSame('11.8.10', $servers[0]->version);
        self::assertSame('2027-01-02T11:00:00+00:00', $servers[0]->startedAt->format(\DATE_ATOM));
        self::assertSame(0.75, $servers[0]->memoryHitRate);
    }

    public function testItGivesEachServerWhenTheDatabasesAreApart(): void
    {
        $servers = $this->findServers(configurationHost: 'central', monitoringHost: 'db');

        self::assertSame(
            [[DatabaseRoleEnum::Monitoring], [DatabaseRoleEnum::Configuration]],
            array_column($servers, 'roles'),
        );
        self::assertSame([200, 100], array_column($servers, 'maxConnectionCount'));
    }

    /**
     * @return list<PartitionedTable>
     */
    private function findPartitionedTables(string|false $preparedDays): array
    {
        $configuration = $this->connection(['`options`' => $preparedDays === false ? [] : [['value' => $preparedDays]]]);
        $monitoring = $this->connection([
            'FROM config' => [['len_storage_mysql' => 365, 'archive_retention' => '31', 'reporting_retention' => 0]],
            'information_schema.PARTITIONS' => [
                ['table_name' => 'data_bin', 'name' => 'p20270102', 'description' => '1798844400', 'row_count' => '12', 'data_size' => '4096', 'index_size' => null],
                ['table_name' => 'data_bin', 'name' => 'pmax', 'description' => 'MAXVALUE', 'row_count' => '0', 'data_size' => '0', 'index_size' => '0'],
            ],
        ]);

        return [...$this->repository($configuration, $monitoring)->findPartitionedTables()];
    }

    /**
     * @return list<DatabaseServer>
     */
    private function findServers(string $configurationHost, string $monitoringHost): array
    {
        $figures = static fn (string $maxConnectionCount): array => [
            'SHOW GLOBAL STATUS' => [
                ['Variable_name' => 'Uptime', 'Value' => '3600'],
                ['Variable_name' => 'Innodb_buffer_pool_read_requests', 'Value' => '100'],
                ['Variable_name' => 'Innodb_buffer_pool_reads', 'Value' => '25'],
            ],
            'SHOW GLOBAL VARIABLES' => [
                ['Variable_name' => 'version', 'Value' => '11.8.10-MariaDB'],
                ['Variable_name' => 'max_connections', 'Value' => $maxConnectionCount],
            ],
        ];

        return [...$this->repository(
            $this->connection($figures('100'), $configurationHost),
            $this->connection($figures('200'), $monitoringHost),
        )->findServers()];
    }

    private function repository(Connection $configuration, Connection $monitoring): DbalDatabaseRepository
    {
        return new DbalDatabaseRepository(
            $configuration,
            $monitoring,
            new TablePartitionTransformer(),
            new DatabaseTableTransformer(),
            new DatabaseServerTransformer(),
            new MockClock('2027-01-02T12:00:00+00:00'),
        );
    }

    /**
     * @param array<string, list<array<string, int|string|null>>> $rowsByQuery by a part of the query that asks for them
     */
    private function connection(array $rowsByQuery, string $host = 'db'): Connection
    {
        $connection = self::createStub(Connection::class);
        $connection->method('getParams')->willReturn(['host' => $host, 'port' => 3306]);
        $connection->method('getDatabasePlatform')->willReturn(new MariaDBPlatform());
        $connection->method('createQueryBuilder')->willReturnCallback(static fn (): QueryBuilder => new QueryBuilder($connection));
        $connection->method('executeQuery')->willReturnCallback(static function (string $sql) use ($rowsByQuery): Result {
            $rows = [];
            foreach ($rowsByQuery as $part => $found) {
                if (str_contains($sql, $part)) {
                    $rows = $found;
                }
            }
            $result = self::createStub(Result::class);
            $result->method('fetchAllAssociative')->willReturn($rows);
            $result->method('fetchAssociative')->willReturn($rows[0] ?? false);
            $result->method('fetchOne')->willReturn($rows === [] ? false : array_values($rows[0])[0]);

            return $result;
        });

        return $connection;
    }
}
