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

use App\MonitoringConfiguration\Domain\Aggregate\Poller\PollerId;
use App\PlatformStatus\Domain\Model\BrokerStatistics\BrokerDirectionEnum;
use App\PlatformStatus\Domain\Model\PollerPerformance\ConfiguredBroker;
use App\PlatformStatus\Domain\Model\PollerPerformance\ConfiguredEndpoint;
use App\PlatformStatus\Domain\Repository\ConfiguredBrokerRepository;
use App\Shared\Domain\Collection;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * @phpstan-type EndpointRowTypeAlias array{config_id: int|string, config_group: string, config_group_id: int|string, config_key: string, config_value: string}
 */
final readonly class DbalConfiguredBrokerRepository implements ConfiguredBrokerRepository
{
    /** Neither the passwords nor the keys: only what tells where the data goes. */
    private const ENDPOINT_KEYS = ['name', 'type', 'host', 'port', 'tls', 'encryption'];

    public function __construct(
        #[Autowire(service: 'doctrine.dbal.default_connection')]
        private Connection $connection,
    ) {
    }

    public function findByPollers(array $pollerIds): Collection
    {
        if ($pollerIds === []) {
            return new Collection([], ConfiguredBroker::class);
        }

        $qb = $this->connection->createQueryBuilder();
        /** @var list<array{config_id: int|string, config_name: string, daemon: int|string|null, ns_nagios_server: int|string}> $rows */
        $rows = $qb->select('config_id', 'config_name', 'daemon', 'ns_nagios_server')
            ->from('cfg_centreonbroker')
            ->where($qb->expr()->in('ns_nagios_server', ':poller_ids'))
            ->andWhere("config_activate = '1'")
            ->orderBy('ns_nagios_server')
            ->addOrderBy('config_id')
            ->setParameter('poller_ids', array_map(static fn (PollerId $pollerId): int => $pollerId->value, $pollerIds), ArrayParameterType::INTEGER)
            ->executeQuery()
            ->fetchAllAssociative();

        $endpoints = $this->findEndpoints(array_map(static fn (array $row): int => (int) $row['config_id'], $rows));

        return new Collection(
            array_map(
                static fn (array $row): ConfiguredBroker => new ConfiguredBroker(
                    id: (int) $row['config_id'],
                    pollerId: new PollerId((int) $row['ns_nagios_server']),
                    name: $row['config_name'],
                    isEngineModule: (int) $row['daemon'] === 0,
                    endpoints: new Collection($endpoints[(int) $row['config_id']] ?? [], ConfiguredEndpoint::class),
                ),
                $rows,
            ),
            ConfiguredBroker::class,
        );
    }

    public function findPollerAddresses(): array
    {
        /** @var list<array{ns_ip_address: string}> $rows */
        $rows = $this->connection->createQueryBuilder()
            ->select('DISTINCT ns_ip_address')
            ->from('nagios_server')
            ->where('ns_ip_address IS NOT NULL')
            ->executeQuery()
            ->fetchAllAssociative();

        return array_column($rows, 'ns_ip_address');
    }

    /**
     * @param list<int> $brokerIds
     *
     * @return array<int, list<ConfiguredEndpoint>>
     */
    private function findEndpoints(array $brokerIds): array
    {
        if ($brokerIds === []) {
            return [];
        }

        $qb = $this->connection->createQueryBuilder();
        /** @var list<EndpointRowTypeAlias> $rows */
        $rows = $qb->select('config_id', 'config_group', 'config_group_id', 'config_key', 'config_value')
            ->from('cfg_centreonbroker_info')
            ->where($qb->expr()->in('config_id', ':ids'))
            ->andWhere($qb->expr()->in('config_group', ':groups'))
            ->andWhere($qb->expr()->in('config_key', ':keys'))
            ->orderBy('config_id')
            ->addOrderBy('config_group')
            ->addOrderBy('config_group_id')
            ->setParameter('ids', $brokerIds, ArrayParameterType::INTEGER)
            ->setParameter('groups', array_column(BrokerDirectionEnum::cases(), 'value'), ArrayParameterType::STRING)
            ->setParameter('keys', self::ENDPOINT_KEYS, ArrayParameterType::STRING)
            ->executeQuery()
            ->fetchAllAssociative();

        $values = [];
        foreach ($rows as $row) {
            $values[(int) $row['config_id']][$row['config_group']][(int) $row['config_group_id']][$row['config_key']] = trim($row['config_value']);
        }

        $endpoints = [];
        foreach ($values as $brokerId => $groups) {
            foreach ($groups as $group => $endpointsOfGroup) {
                foreach ($endpointsOfGroup as $endpoint) {
                    if (($endpoint['name'] ?? '') !== '') {
                        $endpoints[$brokerId][] = $this->endpoint(BrokerDirectionEnum::from($group), $endpoint['name'], $endpoint);
                    }
                }
            }
        }

        return $endpoints;
    }

    /**
     * @param array<string, string> $values
     */
    private function endpoint(BrokerDirectionEnum $direction, string $name, array $values): ConfiguredEndpoint
    {
        $type = $values['type'] ?? '';
        $isOnNetwork = \in_array($type, ['ipv4', 'ipv6', 'bbdo_server', 'bbdo_client'], true) && (int) ($values['port'] ?? 0) > 0;
        $host = $values['host'] ?? '';

        return new ConfiguredEndpoint(
            name: $name,
            direction: $direction,
            type: $type,
            // the host of a server is the address it listens to
            host: $isOnNetwork && $type !== 'bbdo_server' && $host !== '' ? $host : null,
            port: $isOnNetwork ? (int) ($values['port'] ?? 0) : null,
            isEncrypted: match (true) {
                \in_array('yes', [$values['tls'] ?? '', $values['encryption'] ?? ''], true) => true,
                // the brokers agree on it when they connect
                ($values['tls'] ?? '') === 'auto' => null,
                default => false,
            },
        );
    }
}
