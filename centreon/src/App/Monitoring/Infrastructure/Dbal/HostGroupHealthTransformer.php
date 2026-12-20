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

use App\Monitoring\Domain\Model\HostGroupHealth\HostCounts;
use App\Monitoring\Domain\Model\HostGroupHealth\HostGroupHealth;
use App\Monitoring\Domain\Model\HostGroupHealth\HostGroupId;
use App\Monitoring\Domain\Model\HostGroupHealth\HostHealth;
use App\Monitoring\Domain\Model\HostGroupHealth\ServiceProblem;
use App\Shared\Domain\Collection;
use App\Shared\Infrastructure\TransformerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Builds the health of a host group from its name, its ranked host rows and the services in problem of those hosts.
 * Each row repeats the counts of the group's hosts by colour and on a stopped poller.
 *
 * @phpstan-import-type HostHealthRowTypeAlias from HostHealthTransformer
 *
 * @phpstan-type RankedHostRowTypeAlias = array{
 *     host_group_id: int|string,
 *     critical_hosts: int|string,
 *     warning_hosts: int|string,
 *     unknown_hosts: int|string,
 *     pending_hosts: int|string,
 *     ok_hosts: int|string,
 *     stopped_poller_hosts: int|string,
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
 * @phpstan-type HostGroupHealthSourceTypeAlias = array{
 *     id: int,
 *     name: string,
 *     hosts: list<RankedHostRowTypeAlias>,
 *     problems_by_host: array<int, list<ServiceProblem>>,
 * }
 *
 * @implements TransformerInterface<HostGroupHealthSourceTypeAlias, HostGroupHealth>
 */
final readonly class HostGroupHealthTransformer implements TransformerInterface
{
    /**
     * @param TransformerInterface<array{row: HostHealthRowTypeAlias, problems: list<ServiceProblem>}, HostHealth> $hostTransformer
     */
    public function __construct(
        #[Autowire(service: HostHealthTransformer::class)]
        private TransformerInterface $hostTransformer,
    ) {
    }

    public function transform(mixed $from): HostGroupHealth
    {
        $rows = $from['hosts'];

        return new HostGroupHealth(
            hostGroupId: new HostGroupId($from['id']),
            name: $from['name'],
            hostCounts: $rows === [] ? HostCounts::none() : new HostCounts(
                critical: (int) $rows[0]['critical_hosts'],
                warning: (int) $rows[0]['warning_hosts'],
                unknown: (int) $rows[0]['unknown_hosts'],
                pending: (int) $rows[0]['pending_hosts'],
                okCount: (int) $rows[0]['ok_hosts'],
            ),
            hosts: new Collection(
                array_map(
                    fn (array $row): HostHealth => $this->hostTransformer->transform([
                        'row' => $row,
                        'problems' => $from['problems_by_host'][(int) $row['host_id']] ?? [],
                    ]),
                    $rows,
                ),
                HostHealth::class,
            ),
            hostsOnStoppedPoller: $rows === [] ? 0 : (int) $rows[0]['stopped_poller_hosts'],
        );
    }
}
