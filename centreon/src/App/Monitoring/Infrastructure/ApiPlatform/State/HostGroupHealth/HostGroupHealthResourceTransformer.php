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

namespace App\Monitoring\Infrastructure\ApiPlatform\State\HostGroupHealth;

use App\Monitoring\Domain\Model\HostGroupHealth\HostGroupHealth;
use App\Monitoring\Domain\Model\HostGroupHealth\HostHealth;
use App\Monitoring\Domain\Model\HostGroupHealth\ProblemCount;
use App\Monitoring\Domain\Model\HostGroupHealth\ServiceProblem;
use App\Monitoring\Infrastructure\ApiPlatform\Resource\HostGroupHealth\HostCountsOutput;
use App\Monitoring\Infrastructure\ApiPlatform\Resource\HostGroupHealth\HostGroupHealthResource;
use App\Monitoring\Infrastructure\ApiPlatform\Resource\HostGroupHealth\HostHealthOutput;
use App\Monitoring\Infrastructure\ApiPlatform\Resource\HostGroupHealth\ProblemCountOutput;
use App\Monitoring\Infrastructure\ApiPlatform\Resource\HostGroupHealth\ServiceCountsOutput;
use App\Monitoring\Infrastructure\ApiPlatform\Resource\HostGroupHealth\ServiceProblemOutput;
use App\Shared\Infrastructure\TransformerInterface;

/**
 * @implements TransformerInterface<HostGroupHealth, HostGroupHealthResource>
 */
final readonly class HostGroupHealthResourceTransformer implements TransformerInterface
{
    public function transform(mixed $from): HostGroupHealthResource
    {
        return new HostGroupHealthResource(
            id: $from->hostGroupId->value,
            name: $from->name,
            totalHosts: $from->totalHosts(),
            hostCounts: new HostCountsOutput(
                critical: $from->hostCounts->critical,
                warning: $from->hostCounts->warning,
                unknown: $from->hostCounts->unknown,
                pending: $from->hostCounts->pending,
                okCount: $from->hostCounts->okCount,
            ),
            hosts: array_values(array_map($this->host(...), $from->hosts->toArray())),
            hostsOnStoppedPoller: $from->hostsOnStoppedPoller,
        );
    }

    private function host(HostHealth $host): HostHealthOutput
    {
        return new HostHealthOutput(
            id: $host->hostId->value,
            name: $host->name,
            status: $host->status,
            isAcknowledged: $host->isAcknowledged,
            isInDowntime: $host->isInDowntime,
            services: new ServiceCountsOutput(
                total: $host->services->total(),
                okCount: $host->services->okCount,
                pending: $host->services->pending,
                warning: $this->count($host->services->warning),
                critical: $this->count($host->services->critical),
                unknown: $this->count($host->services->unknown),
            ),
            problems: array_values(array_map(
                static fn (ServiceProblem $problem): ServiceProblemOutput => new ServiceProblemOutput(
                    name: $problem->name,
                    status: $problem->status,
                    isAcknowledged: $problem->isAcknowledged,
                    isInDowntime: $problem->isInDowntime,
                ),
                $host->problems->toArray(),
            )),
            color: $host->color,
            isHostDown: $host->isHostDown,
            affectedServices: $host->affectedServices,
            isPollerRunning: $host->isPollerRunning,
        );
    }

    private function count(ProblemCount $count): ProblemCountOutput
    {
        return new ProblemCountOutput(unhandled: $count->unhandled, handled: $count->handled);
    }
}
