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

namespace Tests\App\Monitoring\Infrastructure\Dbal;

use App\Monitoring\Domain\Model\HostGroupHealth\HostCounts;
use App\Monitoring\Domain\Model\HostGroupHealth\HostHealth;
use App\Monitoring\Domain\Model\HostGroupHealth\ServiceProblem;
use App\Monitoring\Domain\Model\HostGroupHealth\ServiceProblemStatusEnum;
use App\Monitoring\Infrastructure\Dbal\HostGroupHealthTransformer;
use App\Monitoring\Infrastructure\Dbal\HostHealthTransformer;
use PHPUnit\Framework\TestCase;

/**
 * @phpstan-import-type RankedHostRowTypeAlias from HostGroupHealthTransformer
 */
final class HostGroupHealthTransformerTest extends TestCase
{
    public function testItBuildsTheGroupWithItsCountsAndItsHostsInTheirOrder(): void
    {
        $disk = new ServiceProblem('Disk', ServiceProblemStatusEnum::Critical, false, false);

        $group = (new HostGroupHealthTransformer(new HostHealthTransformer()))->transform([
            'id' => 7,
            'name' => 'Linux',
            'hosts' => [$this->row(12, 'web-01', critical: 1), $this->row(13, 'db-01')],
            'problems_by_host' => [12 => [$disk], 99 => [new ServiceProblem('Other', ServiceProblemStatusEnum::Warning, false, false)]],
        ]);

        self::assertSame(7, $group->hostGroupId->value);
        self::assertSame('Linux', $group->name);
        self::assertEquals(new HostCounts(critical: 1, warning: 2, unknown: 3, pending: 4, okCount: 5), $group->hostCounts);
        self::assertSame(['web-01', 'db-01'], array_map(static fn (HostHealth $host): string => $host->name, array_values($group->hosts->toArray())));
        $hosts = array_values($group->hosts->toArray());
        self::assertSame([$disk], $hosts[0]->problems->toArray());
        self::assertCount(0, $hosts[1]->problems);
        self::assertSame(6, $group->hostsOnStoppedPoller);
        self::assertSame([true, false], [$hosts[0]->isPollerRunning, $hosts[1]->isPollerRunning]);
    }

    public function testAGroupWithoutHostRowHasNone(): void
    {
        $group = (new HostGroupHealthTransformer(new HostHealthTransformer()))->transform([
            'id' => 7,
            'name' => 'Empty',
            'hosts' => [],
            'problems_by_host' => [],
        ]);

        self::assertEquals(HostCounts::none(), $group->hostCounts);
        self::assertCount(0, $group->hosts);
        self::assertSame(0, $group->hostsOnStoppedPoller);
    }

    /**
     * A row of the ranked hosts, which repeats the counts of the group's hosts by colour, 15 hosts, and on a stopped poller.
     *
     * @return RankedHostRowTypeAlias
     */
    private function row(int $hostId, string $name, int $critical = 0): array
    {
        return [
            'host_group_id' => 7,
            'critical_hosts' => '1',
            'warning_hosts' => '2',
            'unknown_hosts' => '3',
            'pending_hosts' => '4',
            'ok_hosts' => '5',
            'stopped_poller_hosts' => '6',
            'host_id' => (string) $hostId,
            'name' => $name,
            'status' => 0,
            'acknowledged' => 0,
            'in_downtime' => 0,
            'ok_count' => 1,
            'pending_count' => 0,
            'warning_unhandled' => 0,
            'warning_handled' => 0,
            'critical_unhandled' => $critical,
            'critical_handled' => 0,
            'unknown_unhandled' => 0,
            'unknown_handled' => 0,
            'severity' => $critical > 0 ? 4 : 0,
            'is_host_down' => 0,
            'affected_services' => $critical,
            'poller_running' => $hostId === 13 ? '0' : '1',
        ];
    }
}
