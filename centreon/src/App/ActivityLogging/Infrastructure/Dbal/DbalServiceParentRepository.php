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

namespace App\ActivityLogging\Infrastructure\Dbal;

use App\ActivityLogging\Domain\Aggregate\ServiceParent;
use App\ActivityLogging\Domain\Aggregate\ServiceParentTypeEnum;
use App\ActivityLogging\Domain\Aggregate\TargetId;
use App\ActivityLogging\Domain\Aggregate\TargetName;
use App\ActivityLogging\Domain\Aggregate\TargetTypeEnum;
use App\ActivityLogging\Domain\Repository\ServiceParentRepository;
use App\MonitoringConfiguration\Domain\Aggregate\Host\HostId;
use App\MonitoringConfiguration\Domain\Aggregate\HostGroup\HostGroupId;
use App\Shared\Domain\Collection;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Query\QueryBuilder;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Reads the parents of a service from the fields its logs record: the legacy form logs host and host group
 * id lists, src/Core and src/App log a host id.
 */
final readonly class DbalServiceParentRepository implements ServiceParentRepository
{
    private const HOST_FIELDS = ['service_hPars', 'hostId', 'host_id'];
    private const HOST_GROUP_FIELDS = ['service_hgPars'];

    public function __construct(
        #[Autowire(service: 'doctrine.dbal.realtime_connection')]
        private Connection $connection,
        private StoredNameDecoder $nameDecoder,
    ) {
    }

    public function findLatestParents(Collection $serviceIds): Collection
    {
        $idValues = array_values(array_map(static fn (TargetId $id): int => $id->value, $serviceIds->toArray()));
        if ($idValues === []) {
            return new Collection([], ServiceParent::class);
        }

        $parentFields = [...self::HOST_FIELDS, ...self::HOST_GROUP_FIELDS];
        $qb = $this->connection->createQueryBuilder();
        $recordsParents = $this->connection->createQueryBuilder()
            ->select('1')
            ->from('log_action_modification', 'pm')
            ->where('pm.action_log_id = l.action_log_id')
            ->andWhere($qb->expr()->in('pm.field_name', $qb->createNamedParameter($parentFields, ArrayParameterType::STRING)))
            ->andWhere("pm.field_value <> ''");
        $latestLogs = $this->latestLogPerObject($qb, TargetTypeEnum::Service, $idValues)
            ->andWhere('EXISTS (' . $recordsParents->getSQL() . ')');

        $qb->select('latest.object_id', 'm.field_name', 'm.field_value')
            ->from('(' . $latestLogs->getSQL() . ')', 'latest')
            ->innerJoin('latest', 'log_action_modification', 'm', 'm.action_log_id = latest.action_log_id')
            ->where('latest.position = 1')
            ->andWhere($qb->expr()->in('m.field_name', $qb->createNamedParameter($parentFields, ArrayParameterType::STRING)))
            ->orderBy('m.modification_id');

        $hostIds = [];
        $hostGroupIds = [];
        /** @var array{object_id: int|string, field_name: string, field_value: string} $row */
        foreach ($qb->executeQuery()->iterateAssociative() as $row) {
            $serviceId = (int) $row['object_id'];
            if (in_array($row['field_name'], self::HOST_FIELDS, true)) {
                $hostIds[$serviceId] = [...$hostIds[$serviceId] ?? [], ...$this->parseIds($row['field_value'])];
            } else {
                $hostGroupIds[$serviceId] = [...$hostGroupIds[$serviceId] ?? [], ...$this->parseIds($row['field_value'])];
            }
        }

        $parents = [];
        foreach ($idValues as $serviceId) {
            $ids = array_values(array_unique($hostIds[$serviceId] ?? []));
            if ($ids !== []) {
                $parents[$serviceId] = new ServiceParent(ServiceParentTypeEnum::Host, $ids);

                continue;
            }

            $ids = array_values(array_unique($hostGroupIds[$serviceId] ?? []));
            if ($ids !== []) {
                $parents[$serviceId] = new ServiceParent(ServiceParentTypeEnum::HostGroup, $ids);
            }
        }

        return new Collection($parents, ServiceParent::class);
    }

    public function findStoredHostNames(Collection $ids): Collection
    {
        $idValues = array_values(array_map(static fn (HostId $id): int => $id->value, $ids->toArray()));
        $names = $this->findLatestLoggedNames(TargetTypeEnum::Host, $idValues)->toArray();

        $missingIds = array_values(array_diff($idValues, array_keys($names)));
        if ($missingIds !== []) {
            $qb = $this->connection->createQueryBuilder();
            $qb->select('h.host_id', 'h.name')
                ->from('hosts', 'h')
                ->where($qb->expr()->in('h.host_id', $qb->createNamedParameter($missingIds, ArrayParameterType::INTEGER)));

            /** @var array{host_id: int|string, name: string} $row */
            foreach ($qb->executeQuery()->iterateAssociative() as $row) {
                if ($row['name'] !== '') {
                    $names[(int) $row['host_id']] = new TargetName($row['name']);
                }
            }
        }

        return new Collection($names, TargetName::class);
    }

    public function findStoredHostGroupNames(Collection $ids): Collection
    {
        $idValues = array_values(array_map(static fn (HostGroupId $id): int => $id->value, $ids->toArray()));

        return $this->findLatestLoggedNames(TargetTypeEnum::HostGroup, $idValues);
    }

    /**
     * @param list<int> $ids
     *
     * @return Collection<TargetName> by object id, the objects whose latest logged name is empty left out
     */
    private function findLatestLoggedNames(TargetTypeEnum $type, array $ids): Collection
    {
        if ($ids === []) {
            return new Collection([], TargetName::class);
        }

        $qb = $this->connection->createQueryBuilder();
        $latestLogs = $this->latestLogPerObject($qb, $type, $ids)->addSelect('l.object_name');
        $qb->select('latest.object_id', 'latest.object_name')
            ->from('(' . $latestLogs->getSQL() . ')', 'latest')
            ->where('latest.position = 1');

        $names = [];
        /** @var array{object_id: int|string, object_name: string} $row */
        foreach ($qb->executeQuery()->iterateAssociative() as $row) {
            $name = $this->nameDecoder->decode($row['object_name']);
            if ($name !== '') {
                $names[(int) $row['object_id']] = new TargetName($name);
            }
        }

        return new Collection($names, TargetName::class);
    }

    /**
     * The visible logs of these objects, numbered from the latest one (position 1) of each object. The
     * parameters are bound on $outer, the query that embeds this one.
     *
     * @param non-empty-list<int> $objectIds
     */
    private function latestLogPerObject(QueryBuilder $outer, TargetTypeEnum $type, array $objectIds): QueryBuilder
    {
        return $this->connection->createQueryBuilder()
            ->select(
                'l.object_id',
                'l.action_log_id',
                'ROW_NUMBER() OVER (PARTITION BY l.object_id ORDER BY l.action_log_date DESC, l.action_log_id DESC) AS position',
            )
            ->from('log_action', 'l')
            ->where($outer->expr()->in(
                'l.object_type',
                $outer->createNamedParameter(DbalActivityLogRepository::storedTargetTypes($type), ArrayParameterType::STRING),
            ))
            ->andWhere($outer->expr()->in('l.object_id', $outer->createNamedParameter($objectIds, ArrayParameterType::INTEGER)))
            ->andWhere($outer->expr()->in(
                'l.action_type',
                $outer->createNamedParameter(DbalActivityLogRepository::storedActions(), ArrayParameterType::STRING),
            ));
    }

    /**
     * @return list<int>
     */
    private function parseIds(string $commaSeparatedIds): array
    {
        $ids = [];
        foreach (explode(',', $commaSeparatedIds) as $id) {
            $id = trim($id);
            if (ctype_digit($id) && (int) $id > 0) {
                $ids[] = (int) $id;
            }
        }

        return $ids;
    }
}
