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

use App\MonitoringConfiguration\Domain\Aggregate\Poller\Poller;
use App\PlatformStatus\Domain\Model\BrokerStatistics\BrokerDirectionEnum;
use App\PlatformStatus\Domain\Model\BrokerStatistics\MonitoredBroker;
use App\PlatformStatus\Domain\Repository\MonitoredBrokerRepository;
use App\Shared\Domain\Collection;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

final readonly class DbalMonitoredBrokerRepository implements MonitoredBrokerRepository
{
    public function __construct(
        #[Autowire(service: 'doctrine.dbal.default_connection')]
        private Connection $connection,
    ) {
    }

    public function findByPollers(Collection $pollers): Collection
    {
        /** @var array<int, Poller> $pollersById */
        $pollersById = [];
        foreach ($pollers as $poller) {
            $pollersById[$poller->id()->value] = $poller;
        }
        if ($pollersById === []) {
            return new Collection([], MonitoredBroker::class);
        }

        $qb = $this->connection->createQueryBuilder();
        /** @var list<array{config_id: int|string, config_name: string, cache_directory: string|null, ns_nagios_server: int|string}> $rows */
        $rows = $qb->select('config_id', 'config_name', 'cache_directory', 'ns_nagios_server')
            ->from('cfg_centreonbroker')
            ->where($qb->expr()->in('ns_nagios_server', ':poller_ids'))
            ->andWhere("config_activate = '1'")
            ->andWhere("stats_activate = '1'")
            ->orderBy('ns_nagios_server')
            ->addOrderBy('daemon', 'DESC')
            ->addOrderBy('config_id')
            ->setParameter('poller_ids', array_keys($pollersById), ArrayParameterType::INTEGER)
            ->executeQuery()
            ->fetchAllAssociative();

        $directions = $this->findDirections(array_map(static fn (array $row): int => (int) $row['config_id'], $rows));

        return new Collection(
            array_map(
                static fn (array $row): MonitoredBroker => new MonitoredBroker(
                    pollerId: $pollersById[(int) $row['ns_nagios_server']]->id(),
                    name: $row['config_name'],
                    cacheDirectory: (string) $row['cache_directory'],
                    isLocal: $pollersById[(int) $row['ns_nagios_server']]->isCentral,
                    directions: $directions[(int) $row['config_id']] ?? [],
                ),
                $rows,
            ),
            MonitoredBroker::class,
        );
    }

    public function isCollectionEnabled(): bool
    {
        $value = $this->connection->fetchOne("SELECT `value` FROM options WHERE `key` = 'enable_broker_stats'");

        return is_numeric($value) && (int) $value === 1;
    }

    /**
     * @param list<int> $brokerIds
     *
     * @return array<int, array<string, BrokerDirectionEnum>>
     */
    private function findDirections(array $brokerIds): array
    {
        if ($brokerIds === []) {
            return [];
        }

        $qb = $this->connection->createQueryBuilder();
        /** @var list<array{config_id: int|string, config_value: string, config_group: string}> $rows */
        $rows = $qb->select('config_id', 'config_value', 'config_group')
            ->from('cfg_centreonbroker_info')
            ->where($qb->expr()->in('config_id', ':ids'))
            ->andWhere("config_key = 'name'")
            ->andWhere($qb->expr()->in('config_group', ':groups'))
            ->setParameter('ids', $brokerIds, ArrayParameterType::INTEGER)
            ->setParameter('groups', array_column(BrokerDirectionEnum::cases(), 'value'), ArrayParameterType::STRING)
            ->executeQuery()
            ->fetchAllAssociative();

        $directions = [];
        foreach ($rows as $row) {
            $directions[(int) $row['config_id']][$row['config_value']] = BrokerDirectionEnum::from($row['config_group']);
        }

        return $directions;
    }
}
