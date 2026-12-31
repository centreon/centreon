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

namespace App\Monitoring\Domain\Model\HostGroupHealth;

use App\Shared\Domain\Collection;
use Webmozart\Assert\Assert;

/**
 * One host with its service counts and first service problems. Its colour, isHostDown and affectedServices depend
 * on whether the request ignores handled problems.
 */
final readonly class HostHealth
{
    /**
     * At most this many services in problem are listed for a host; the counts still cover them all.
     */
    public const MAX_LISTED_PROBLEMS = 5;

    /**
     * A poller silent for this many seconds or more counts as not running, as the poller status of the header shows
     * it.
     */
    public const POLLER_ALIVE_TIMEOUT = 600;

    /**
     * @param Collection<ServiceProblem> $problems
     * @param bool $isPollerRunning false when its poller is stopped or silent: its statuses may be out of date
     */
    public function __construct(
        public HostId $hostId,
        public string $name,
        public HostStatusEnum $status,
        public bool $isAcknowledged,
        public bool $isInDowntime,
        public ServiceCounts $services,
        public Collection $problems,
        public HostColorEnum $color,
        public bool $isHostDown,
        public int $affectedServices,
        public bool $isPollerRunning,
    ) {
        Assert::stringNotEmpty($name);
        Assert::lessThanEq(count($problems), self::MAX_LISTED_PROBLEMS);
        Assert::lessThanEq(count($problems), $services->problems(), 'A host cannot list more services in problem than it counts.');
        Assert::range($affectedServices, 0, $services->problems(), 'A host cannot have more services in its colour than in problem.');
        Assert::true(
            ! $isHostDown || ($color === HostColorEnum::Critical && in_array($status, [HostStatusEnum::Down, HostStatusEnum::Unreachable], true)),
            'A host counted down is down or unreachable, and critical.',
        );
    }
}
