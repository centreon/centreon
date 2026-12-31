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

namespace App\Monitoring\Infrastructure\Dbal;

use App\Monitoring\Domain\Model\HostGroupHealth\HostColorEnum;
use App\Monitoring\Domain\Model\HostGroupHealth\HostHealth;
use App\Monitoring\Domain\Model\HostGroupHealth\HostId;
use App\Monitoring\Domain\Model\HostGroupHealth\HostStatusEnum;
use App\Monitoring\Domain\Model\HostGroupHealth\ProblemCount;
use App\Monitoring\Domain\Model\HostGroupHealth\ServiceCounts;
use App\Monitoring\Domain\Model\HostGroupHealth\ServiceProblem;
use App\Shared\Domain\Collection;
use App\Shared\Infrastructure\TransformerInterface;

/**
 * Builds the health of a host from its row of the real-time `resources` table, aggregated with the counts of its
 * services, and from its services in problem.
 *
 * @phpstan-type HostHealthRowTypeAlias = array{
 *     host_id: int|string,
 *     name: string,
 *     status: int|string|null,
 *     acknowledged: int|string,
 *     in_downtime: int|string,
 *     ok_count: int|string,
 *     pending_count: int|string,
 *     warning_unhandled: int|string,
 *     warning_handled: int|string,
 *     critical_unhandled: int|string,
 *     critical_handled: int|string,
 *     unknown_unhandled: int|string,
 *     unknown_handled: int|string,
 *     severity: int|string,
 *     is_host_down: int|string,
 *     affected_services: int|string,
 *     poller_running: int|string,
 * }
 *
 * @implements TransformerInterface<array{row: HostHealthRowTypeAlias, problems: list<ServiceProblem>}, HostHealth>
 */
final readonly class HostHealthTransformer implements TransformerInterface
{
    /**
     * The colour of a host by its rank in the ranking query: the higher, the more severe.
     */
    public const COLOR_RANKS = [
        4 => HostColorEnum::Critical,
        3 => HostColorEnum::Warning,
        2 => HostColorEnum::Unknown,
        1 => HostColorEnum::Pending,
        0 => HostColorEnum::Ok,
    ];

    public function transform(mixed $from): HostHealth
    {
        $row = $from['row'];
        $services = new ServiceCounts(
            okCount: (int) $row['ok_count'],
            pending: (int) $row['pending_count'],
            warning: new ProblemCount((int) $row['warning_unhandled'], (int) $row['warning_handled']),
            critical: new ProblemCount((int) $row['critical_unhandled'], (int) $row['critical_handled']),
            unknown: new ProblemCount((int) $row['unknown_unhandled'], (int) $row['unknown_handled']),
        );

        return new HostHealth(
            hostId: new HostId((int) $row['host_id']),
            name: $row['name'],
            status: $this->status($row['status']),
            isAcknowledged: (int) $row['acknowledged'] === 1,
            isInDowntime: (int) $row['in_downtime'] === 1,
            services: $services,
            problems: new Collection(
                // Counts and problems come from two queries: a problem that ended in between may still be listed,
                // so cut the list to the count.
                array_slice($from['problems'], 0, min(HostHealth::MAX_LISTED_PROBLEMS, $services->problems())),
                ServiceProblem::class,
            ),
            color: self::COLOR_RANKS[(int) $row['severity']] ?? throw new \UnexpectedValueException(
                sprintf('Unknown host colour rank %s.', $row['severity'])
            ),
            isHostDown: (int) $row['is_host_down'] === 1,
            affectedServices: (int) $row['affected_services'],
            isPollerRunning: (int) $row['poller_running'] === 1,
        );
    }

    /**
     * A host never checked yet has no status: it is pending, as a host whose status is 4.
     */
    private function status(int|string|null $status): HostStatusEnum
    {
        return match ($status === null ? null : (int) $status) {
            0 => HostStatusEnum::Up,
            1 => HostStatusEnum::Down,
            2 => HostStatusEnum::Unreachable,
            4, null => HostStatusEnum::Pending,
            default => throw new \UnexpectedValueException(sprintf('Unknown host status %s.', $status)),
        };
    }
}
