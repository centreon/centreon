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

namespace App\Performance\Infrastructure\Dbal;

use App\Performance\Domain\Exception\TooManyStatusChangesException;
use App\Performance\Domain\Model\GraphService;
use App\Performance\Domain\Model\ServiceStatusEnum;
use App\Performance\Domain\Model\StatusHistory;
use App\Performance\Domain\Model\TimeWindow;
use App\Performance\Domain\Repository\StatusHistoryReader;
use Doctrine\DBAL\Connection;
use Psr\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Webmozart\Assert\Assert;

/**
 * Reads the hard states of services from the engine logs of the real-time storage: service alerts and the
 * current states the engine logs when it starts. Every query names the exact host and service pairs it was
 * given, never a host or a service id alone.
 */
final readonly class DbalStatusHistoryReader implements StatusHistoryReader
{
    // logs.msg_type and logs.type codes
    private const SERVICE_ALERT = 0;
    private const CURRENT_SERVICE_STATE = 8;
    private const HARD_STATE = 1;

    /**
     * @param positive-int $maxChanges see StatusHistoryReader::MAX_CHANGES; a test lowers it to reach the bound
     */
    public function __construct(
        #[Autowire(service: 'doctrine.dbal.realtime_connection')]
        private Connection $connection,
        private ClockInterface $clock,
        private int $maxChanges = self::MAX_CHANGES,
    ) {
    }

    public function read(array $services, TimeWindow $window): array
    {
        Assert::notEmpty($services);
        [$pairs, $parameters] = $this->pairCondition($services);
        $parameters['start'] = $window->start->getTimestamp();
        $parameters['end'] = $window->end->getTimestamp();
        // the state before the window is looked for no further back than the longest window, to bound the scan of
        // the logs table: a service with no state logged in that time starts with no known state
        $parameters['lookback'] = $window->start->getTimestamp() - TimeWindow::MAX_DAYS * 86400;
        $states = sprintf('l.msg_type IN (%d, %d) AND l.type = %d', self::SERVICE_ALERT, self::CURRENT_SERVICE_STATE, self::HARD_STATE);

        // Several logs of a pair may share the last second before the window: they come in the order they were
        // written, so the last one written wins.
        /** @var array<string, ServiceStatusEnum> $initial last state before the window, by pair */
        $initial = [];
        $rows = $this->connection->fetchAllAssociative(
            "SELECT l.host_id, l.service_id, l.status
            FROM logs l
            INNER JOIN (
                SELECT l.host_id, l.service_id, MAX(l.ctime) AS ctime
                FROM logs l
                WHERE ({$pairs}) AND {$states} AND l.ctime >= :lookback AND l.ctime < :start
                GROUP BY l.host_id, l.service_id
            ) last_change ON last_change.host_id = l.host_id AND last_change.service_id = l.service_id
                AND last_change.ctime = l.ctime
            WHERE {$states}
            ORDER BY l.log_id",
            $parameters,
        );
        foreach ($rows as $row) {
            if (($status = $this->status($row)) instanceof ServiceStatusEnum) {
                $initial[$this->key($row)] = $status;
            }
        }

        // one row more than allowed tells too many changes from exactly enough
        $rows = $this->connection->fetchAllAssociative(
            "SELECT l.host_id, l.service_id, l.status, l.ctime
            FROM logs l
            WHERE ({$pairs}) AND {$states} AND l.ctime >= :start AND l.ctime < :end
            ORDER BY l.ctime, l.log_id
            LIMIT " . ($this->maxChanges + 1),
            $parameters,
        );
        if (count($rows) > $this->maxChanges) {
            throw new TooManyStatusChangesException($this->maxChanges);
        }

        /** @var array<string, list<array{int, ServiceStatusEnum}>> $changes */
        $changes = [];
        foreach ($rows as $row) {
            if (($status = $this->status($row)) instanceof ServiceStatusEnum) {
                Assert::numeric($row['ctime']);
                $changes[$this->key($row)][] = [(int) $row['ctime'], $status];
            }
        }

        $now = $this->clock->now();

        return array_map(
            function (GraphService $service) use ($initial, $changes, $window, $now): StatusHistory {
                $key = $service->hostId . ':' . $service->serviceId;

                return StatusHistory::fromChanges($service, $initial[$key] ?? null, $changes[$key] ?? [], $window, $now);
            },
            $services,
        );
    }

    /**
     * @param non-empty-list<GraphService> $services
     *
     * @return array{string, array<string, int>}
     */
    private function pairCondition(array $services): array
    {
        $conditions = [];
        $parameters = [];
        foreach (array_values($services) as $index => $service) {
            $conditions[] = "(l.host_id = :host{$index} AND l.service_id = :service{$index})";
            $parameters["host{$index}"] = $service->hostId;
            $parameters["service{$index}"] = $service->serviceId;
        }

        return [implode(' OR ', $conditions), $parameters];
    }

    /**
     * @param array<string, mixed> $row
     */
    private function key(array $row): string
    {
        Assert::numeric($row['host_id']);
        Assert::numeric($row['service_id']);

        return (int) $row['host_id'] . ':' . (int) $row['service_id'];
    }

    /**
     * Null for a code that is not a service state, such as pending: that log is not drawn.
     *
     * @param array<string, mixed> $row
     */
    private function status(array $row): ?ServiceStatusEnum
    {
        return is_numeric($row['status']) ? ServiceStatusEnum::tryFrom((int) $row['status']) : null;
    }
}
