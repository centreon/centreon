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

use App\PlatformStatus\Domain\Model\PollerPerformance\EngineActivity;
use App\PlatformStatus\Domain\Model\PollerPerformance\EngineStateEnum;
use App\PlatformStatus\Domain\Repository\EngineActivityRepository;
use App\Shared\Domain\Collection;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * @phpstan-type InstanceRowTypeAlias array{instance_id: int|string, running: int|string|null, outdated: int|string, version: string|null, start_time: int|string|null, last_alive: int|string|null}
 */
final readonly class DbalEngineActivityRepository implements EngineActivityRepository
{
    public function __construct(
        #[Autowire(service: 'doctrine.dbal.realtime_connection')]
        private Connection $connection,
    ) {
    }

    public function findByPollers(Collection $pollers): Collection
    {
        // an engine reports the uid of its poller, or its id when it is older
        $pollerIds = [];
        foreach ($pollers as $poller) {
            $pollerIds[$poller->id()->value] = $poller->id()->value;
            $pollerIds[$poller->uid->value] = $poller->id()->value;
        }
        if ($pollerIds === []) {
            return new Collection([], EngineActivity::class);
        }

        $qb = $this->connection->createQueryBuilder();
        /** @var list<InstanceRowTypeAlias> $rows */
        $rows = $qb->select('instance_id', 'running', 'outdated', 'version', 'start_time', 'last_alive')
            ->from('instances')
            ->where($qb->expr()->in('instance_id', ':ids'))
            ->andWhere('deleted = 0')
            // the last one that gave a sign of life wins
            ->orderBy('last_alive')
            ->setParameter('ids', array_keys($pollerIds), ArrayParameterType::INTEGER)
            ->executeQuery()
            ->fetchAllAssociative();

        $averages = $this->findAverages($pollerIds);

        $activities = [];
        foreach ($rows as $row) {
            $pollerId = $pollerIds[(int) $row['instance_id']];
            $average = $averages[$pollerId] ?? [];
            $activities[$pollerId] = new EngineActivity(
                state: (int) $row['running'] === 1 && (int) $row['outdated'] === 0 ? EngineStateEnum::Running : EngineStateEnum::Stopped,
                version: $row['version'],
                startedAt: $this->date($row['start_time']),
                lastAliveAt: $this->date($row['last_alive']),
                hostCheckLatency: $average['Host Check Latency'] ?? null,
                serviceCheckLatency: $average['Service Check Latency'] ?? null,
                hostCheckExecutionTime: $average['Host Check Execution Time'] ?? null,
                serviceCheckExecutionTime: $average['Service Check Execution Time'] ?? null,
            );
        }

        return new Collection($activities, EngineActivity::class);
    }

    /**
     * @param array<int, int> $pollerIds
     *
     * @return array<int, array<string, float>> by id of poller, then by label
     */
    private function findAverages(array $pollerIds): array
    {
        $qb = $this->connection->createQueryBuilder();
        /** @var list<array{instance_id: int|string, stat_label: string, stat_value: string}> $rows */
        $rows = $qb->select('instance_id', 'stat_label', 'stat_value')
            ->from('nagios_stats')
            ->where($qb->expr()->in('instance_id', ':ids'))
            ->andWhere("stat_key = 'Average'")
            ->setParameter('ids', array_keys($pollerIds), ArrayParameterType::INTEGER)
            ->executeQuery()
            ->fetchAllAssociative();

        $averages = [];
        foreach ($rows as $row) {
            // gorgone ends some labels with a space
            $averages[$pollerIds[(int) $row['instance_id']]][trim($row['stat_label'])] = (float) $row['stat_value'];
        }

        return $averages;
    }

    private function date(int|string|null $timestamp): ?\DateTimeImmutable
    {
        return (int) $timestamp > 0 ? new \DateTimeImmutable('@' . (int) $timestamp) : null;
    }
}
