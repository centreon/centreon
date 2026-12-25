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

namespace Tests\App\Monitoring\Infrastructure\ApiPlatform\State\HostGroupHealth;

use App\Monitoring\Domain\Model\HostGroupHealth\HostColorEnum;
use App\Monitoring\Domain\Model\HostGroupHealth\HostCounts;
use App\Monitoring\Domain\Model\HostGroupHealth\HostGroupHealth;
use App\Monitoring\Domain\Model\HostGroupHealth\HostGroupId;
use App\Monitoring\Domain\Model\HostGroupHealth\HostHealth;
use App\Monitoring\Domain\Model\HostGroupHealth\HostId;
use App\Monitoring\Domain\Model\HostGroupHealth\HostStatusEnum;
use App\Monitoring\Domain\Model\HostGroupHealth\ProblemCount;
use App\Monitoring\Domain\Model\HostGroupHealth\ServiceCounts;
use App\Monitoring\Domain\Model\HostGroupHealth\ServiceProblem;
use App\Monitoring\Domain\Model\HostGroupHealth\ServiceProblemStatusEnum;
use App\Monitoring\Infrastructure\ApiPlatform\Resource\HostGroupHealth\HostCountsOutput;
use App\Monitoring\Infrastructure\ApiPlatform\Resource\HostGroupHealth\HostGroupHealthResource;
use App\Monitoring\Infrastructure\ApiPlatform\Resource\HostGroupHealth\HostHealthOutput;
use App\Monitoring\Infrastructure\ApiPlatform\Resource\HostGroupHealth\ProblemCountOutput;
use App\Monitoring\Infrastructure\ApiPlatform\Resource\HostGroupHealth\ServiceCountsOutput;
use App\Monitoring\Infrastructure\ApiPlatform\Resource\HostGroupHealth\ServiceProblemOutput;
use App\Monitoring\Infrastructure\ApiPlatform\State\HostGroupHealth\HostGroupHealthResourceTransformer;
use App\Shared\Domain\Collection;
use PHPUnit\Framework\TestCase;

final class HostGroupHealthResourceTransformerTest extends TestCase
{
    public function testItExposesTheGroupItsHostsAndTheirServiceTotals(): void
    {
        $health = new HostGroupHealth(
            hostGroupId: new HostGroupId(3),
            name: 'Linux',
            hostCounts: new HostCounts(critical: 1, warning: 2, unknown: 3, pending: 0, okCount: 3),
            hosts: new Collection([
                new HostHealth(
                    hostId: new HostId(12),
                    name: 'web-01',
                    status: HostStatusEnum::Up,
                    isAcknowledged: false,
                    isInDowntime: true,
                    services: new ServiceCounts(
                        okCount: 7,
                        pending: 1,
                        warning: new ProblemCount(unhandled: 1, handled: 0),
                        critical: new ProblemCount(unhandled: 0, handled: 2),
                        unknown: ProblemCount::none(),
                    ),
                    problems: new Collection([new ServiceProblem('Disk', ServiceProblemStatusEnum::Critical, true, false)], ServiceProblem::class),
                    color: HostColorEnum::Warning,
                    isHostDown: false,
                    affectedServices: 1,
                    isPollerRunning: false,
                ),
            ], HostHealth::class),
            hostsOnStoppedPoller: 4,
        );

        self::assertEquals(
            new HostGroupHealthResource(
                id: 3,
                name: 'Linux',
                totalHosts: 9,
                hostCounts: new HostCountsOutput(critical: 1, warning: 2, unknown: 3, pending: 0, okCount: 3),
                hosts: [
                    new HostHealthOutput(
                        id: 12,
                        name: 'web-01',
                        status: HostStatusEnum::Up,
                        isAcknowledged: false,
                        isInDowntime: true,
                        services: new ServiceCountsOutput(
                            total: 11,
                            okCount: 7,
                            pending: 1,
                            warning: new ProblemCountOutput(unhandled: 1, handled: 0),
                            critical: new ProblemCountOutput(unhandled: 0, handled: 2),
                            unknown: new ProblemCountOutput(unhandled: 0, handled: 0),
                        ),
                        problems: [new ServiceProblemOutput('Disk', ServiceProblemStatusEnum::Critical, true, false)],
                        color: HostColorEnum::Warning,
                        isHostDown: false,
                        affectedServices: 1,
                        isPollerRunning: false,
                    ),
                ],
                hostsOnStoppedPoller: 4,
            ),
            (new HostGroupHealthResourceTransformer())->transform($health),
        );
    }
}
