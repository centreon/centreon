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

namespace App\PlatformStatus\Infrastructure\Dbal;

use App\PlatformStatus\Domain\Model\Databases\Database;
use App\PlatformStatus\Domain\Model\Databases\DatabaseRoleEnum;
use App\PlatformStatus\Domain\Model\Databases\DatabaseServer;
use App\PlatformStatus\Domain\Model\Databases\DatabaseTable;
use App\PlatformStatus\Domain\Model\Databases\PartitionedTable;
use App\PlatformStatus\Domain\Model\Databases\TablePartition;
use App\PlatformStatus\Domain\Repository\DatabaseRepository;
use App\Shared\Domain\Collection;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Psr\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

final readonly class DbalDatabaseRepository implements DatabaseRepository
{
    /** The tables split by day, each with the setting that tells how long it is kept. */
    private const RETENTION_SETTINGS = [
        'data_bin' => 'len_storage_mysql',
        'logs' => 'archive_retention',
        'log_archive_host' => 'reporting_retention',
        'log_archive_service' => 'reporting_retention',
    ];

    /** As the daily task does without the setting. */
    private const DEFAULT_PREPARED_DAYS = 10;
    private const STATUSES = [
        'Uptime',
        'Threads_connected',
        'Max_used_connections',
        'Innodb_buffer_pool_reads',
        'Innodb_buffer_pool_read_requests',
    ];
    private const VARIABLES = ['version', 'version_comment', 'max_connections', 'innodb_buffer_pool_size'];

    public function __construct(
        #[Autowire(service: 'doctrine.dbal.default_connection')]
        private Connection $configurationConnection,
        #[Autowire(service: 'doctrine.dbal.realtime_connection')]
        private Connection $monitoringConnection,
        private ClockInterface $clock,
    ) {
    }

    public function findServers(): Collection
    {
        $servers = $this->areOnTheSameServer()
            ? [$this->server($this->monitoringConnection, [DatabaseRoleEnum::Configuration, DatabaseRoleEnum::Monitoring])]
            : [
                $this->server($this->monitoringConnection, [DatabaseRoleEnum::Monitoring]),
                $this->server($this->configurationConnection, [DatabaseRoleEnum::Configuration]),
            ];

        return new Collection($servers, DatabaseServer::class);
    }

    public function findDatabases(): Collection
    {
        return new Collection([
            $this->database($this->monitoringConnection, DatabaseRoleEnum::Monitoring),
            $this->database($this->configurationConnection, DatabaseRoleEnum::Configuration),
        ], Database::class);
    }

    public function findPartitionedTables(): Collection
    {
        $retentions = $this->monitoringConnection->createQueryBuilder()
            ->select(...array_values(array_unique(self::RETENTION_SETTINGS)))
            ->from('config')
            ->setMaxResults(1)
            ->executeQuery()
            ->fetchAssociative();
        $preparedDays = $this->configurationConnection->createQueryBuilder()
            ->select('`value`')
            ->from('`options`')
            ->where("`key` = 'partitioning_retention_forward'")
            ->executeQuery()
            ->fetchOne();
        $partitions = $this->findPartitions();

        $tables = [];
        foreach (self::RETENTION_SETTINGS as $name => $setting) {
            $retention = $retentions[$setting] ?? null;
            $tables[] = new PartitionedTable(
                name: $name,
                // the cleaning keeps everything when it is not a positive number
                retentionInDays: is_numeric($retention) && (int) $retention > 0 ? (int) $retention : null,
                preparedDays: is_numeric($preparedDays) ? max(0, (int) $preparedDays) : self::DEFAULT_PREPARED_DAYS,
                partitions: new Collection($partitions[$name] ?? [], TablePartition::class),
            );
        }

        return new Collection($tables, PartitionedTable::class);
    }

    /**
     * @return array<string, list<TablePartition>> by name of table
     */
    private function findPartitions(): array
    {
        $this->askForFreshFigures($this->monitoringConnection);

        $qb = $this->monitoringConnection->createQueryBuilder();
        /** @var list<array{table_name: string, name: string, description: string|null, row_count: int|string|null, data_size: int|string|null, index_size: int|string|null}> $rows */
        $rows = $qb
            ->select(
                'TABLE_NAME AS table_name',
                'PARTITION_NAME AS name',
                'PARTITION_DESCRIPTION AS description',
                'TABLE_ROWS AS row_count',
                'DATA_LENGTH AS data_size',
                'INDEX_LENGTH AS index_size',
            )
            ->from('information_schema.PARTITIONS')
            ->where('TABLE_SCHEMA = DATABASE()')
            ->andWhere($qb->expr()->in('TABLE_NAME', ':tables'))
            ->andWhere('PARTITION_NAME IS NOT NULL')
            ->orderBy('TABLE_NAME')
            ->addOrderBy('PARTITION_ORDINAL_POSITION')
            ->setParameter('tables', array_keys(self::RETENTION_SETTINGS), ArrayParameterType::STRING)
            ->executeQuery()
            ->fetchAllAssociative();

        $partitions = [];
        foreach ($rows as $row) {
            $partitions[$row['table_name']][] = new TablePartition(
                name: $row['name'],
                // MAXVALUE for the last one
                endsAt: is_numeric($row['description']) ? $this->clock->now()->setTimestamp((int) $row['description']) : null,
                rowCount: (int) $row['row_count'],
                dataSize: (int) $row['data_size'],
                indexSize: (int) $row['index_size'],
            );
        }

        return $partitions;
    }

    private function database(Connection $connection, DatabaseRoleEnum $role): Database
    {
        $this->askForFreshFigures($connection);

        /** @var list<array{name: string, row_count: int|string|null, data_size: int|string|null, index_size: int|string|null, free_size: int|string|null}> $rows */
        $rows = $connection->createQueryBuilder()
            ->select(
                'TABLE_NAME AS name',
                'TABLE_ROWS AS row_count',
                'DATA_LENGTH AS data_size',
                'INDEX_LENGTH AS index_size',
                'DATA_FREE AS free_size',
            )
            ->from('information_schema.TABLES')
            ->where('TABLE_SCHEMA = DATABASE()')
            ->andWhere("TABLE_TYPE = 'BASE TABLE'")
            ->orderBy('TABLE_NAME')
            ->executeQuery()
            ->fetchAllAssociative();
        $name = $connection->executeQuery('SELECT DATABASE()')->fetchOne();
        \assert(\is_string($name));

        return new Database($role, $name, new Collection(
            array_map(
                static fn (array $row): DatabaseTable => new DatabaseTable(
                    name: $row['name'],
                    rowCount: (int) $row['row_count'],
                    dataSize: (int) $row['data_size'],
                    indexSize: (int) $row['index_size'],
                    freeSize: (int) $row['free_size'],
                ),
                $rows,
            ),
            DatabaseTable::class,
        ));
    }

    /**
     * @param non-empty-list<DatabaseRoleEnum> $roles
     */
    private function server(Connection $connection, array $roles): DatabaseServer
    {
        $statuses = $this->show($connection, 'STATUS', self::STATUSES);
        $variables = $this->show($connection, 'VARIABLES', self::VARIABLES);
        $version = $variables['version'] ?? '';
        $reads = (int) ($statuses['Innodb_buffer_pool_read_requests'] ?? 0);
        $diskReads = (int) ($statuses['Innodb_buffer_pool_reads'] ?? 0);

        return new DatabaseServer(
            roles: $roles,
            engine: match (true) {
                mb_stripos($version . ($variables['version_comment'] ?? ''), 'mariadb') !== false => 'MariaDB',
                mb_stripos($variables['version_comment'] ?? '', 'percona') !== false => 'Percona Server',
                default => 'MySQL',
            },
            version: explode('-', $version)[0],
            startedAt: $this->clock->now()->modify(\sprintf('-%d seconds', (int) ($statuses['Uptime'] ?? 0))),
            connectionCount: (int) ($statuses['Threads_connected'] ?? 0),
            highestConnectionCount: (int) ($statuses['Max_used_connections'] ?? 0),
            maxConnectionCount: (int) ($variables['max_connections'] ?? 0),
            memorySize: (int) ($variables['innodb_buffer_pool_size'] ?? 0),
            memoryHitRate: $reads === 0 ? null : max(0.0, 1 - $diskReads / $reads),
        );
    }

    /**
     * @param 'STATUS'|'VARIABLES' $what
     * @param list<string> $names
     *
     * @return array<string, string>
     */
    private function show(Connection $connection, string $what, array $names): array
    {
        /** @var list<array{Variable_name: string, Value: string}> $rows */
        $rows = $connection->executeQuery(
            "SHOW GLOBAL {$what} WHERE Variable_name IN (:names)",
            ['names' => $names],
            ['names' => ArrayParameterType::STRING],
        )->fetchAllAssociative();

        return array_column($rows, 'Value', 'Variable_name');
    }

    /**
     * MySQL gives figures that are up to a day old otherwise. MariaDB has no such setting.
     */
    private function askForFreshFigures(Connection $connection): void
    {
        if ($connection->executeQuery("SHOW VARIABLES LIKE 'information_schema_stats_expiry'")->fetchAssociative() !== false) {
            $connection->executeStatement('SET SESSION information_schema_stats_expiry = 0');
        }
    }

    private function areOnTheSameServer(): bool
    {
        $configuration = $this->configurationConnection->getParams();
        $monitoring = $this->monitoringConnection->getParams();

        return ($configuration['host'] ?? null) === ($monitoring['host'] ?? null)
            && ($configuration['port'] ?? null) === ($monitoring['port'] ?? null);
    }
}
