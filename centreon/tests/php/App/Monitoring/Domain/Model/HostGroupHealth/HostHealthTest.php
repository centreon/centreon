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

namespace Tests\App\Monitoring\Domain\Model\HostGroupHealth;

use App\Monitoring\Domain\Model\HostGroupHealth\HostHealth;
use App\Monitoring\Domain\Model\HostGroupHealth\HostStatusEnum;
use App\Monitoring\Domain\Model\HostGroupHealth\ProblemCount;
use App\Monitoring\Domain\Model\HostGroupHealth\ServiceCounts;
use App\Monitoring\Domain\Model\HostGroupHealth\ServiceProblem;
use App\Monitoring\Domain\Model\HostGroupHealth\ServiceProblemStatusEnum;
use App\MonitoringConfiguration\Domain\Aggregate\Host\HostId;
use App\Shared\Domain\Collection;
use PHPUnit\Framework\TestCase;
use Webmozart\Assert\InvalidArgumentException;

final class HostHealthTest extends TestCase
{
    public function testItHoldsItsStateAndServices(): void
    {
        $problem = new ServiceProblem('Disk', ServiceProblemStatusEnum::Critical, false, false);
        $host = $this->host(services: $this->countsWithCriticals(1), problems: [$problem]);

        self::assertSame(12, $host->hostId->value);
        self::assertSame('web-01', $host->name);
        self::assertSame(HostStatusEnum::Up, $host->status);
        self::assertSame([$problem], $host->problems->toArray());
    }

    public function testItListsAtMostTheMaximumOfProblems(): void
    {
        $problems = array_map(
            static fn (int $index): ServiceProblem => new ServiceProblem("Disk {$index}", ServiceProblemStatusEnum::Critical, false, false),
            range(1, HostHealth::MAX_LISTED_PROBLEMS + 1),
        );

        $this->expectException(InvalidArgumentException::class);

        $this->host(services: $this->countsWithCriticals(HostHealth::MAX_LISTED_PROBLEMS + 1), problems: $problems);
    }

    public function testItCannotListMoreProblemsThanItCounts(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->host(services: ServiceCounts::none(), problems: [new ServiceProblem('Disk', ServiceProblemStatusEnum::Warning, false, false)]);
    }

    public function testItRejectsAnEmptyName(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new HostHealth(new HostId(1), '', HostStatusEnum::Up, false, false, ServiceCounts::none(), new Collection([], ServiceProblem::class));
    }

    /**
     * @param list<ServiceProblem> $problems
     */
    private function host(ServiceCounts $services, array $problems): HostHealth
    {
        return new HostHealth(
            hostId: new HostId(12),
            name: 'web-01',
            status: HostStatusEnum::Up,
            isAcknowledged: false,
            isInDowntime: false,
            services: $services,
            problems: new Collection($problems, ServiceProblem::class),
        );
    }

    private function countsWithCriticals(int $criticals): ServiceCounts
    {
        return new ServiceCounts(
            okCount: 0,
            pending: 0,
            warning: ProblemCount::none(),
            critical: new ProblemCount(unhandled: $criticals, handled: 0),
            unknown: ProblemCount::none(),
        );
    }
}
