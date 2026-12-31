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
 * The health of a host group: how many of its hosts are of each colour, and its hosts the most severe first, up
 * to a limit. A host on a poller that is not running keeps its last colour, and is counted apart as well.
 */
final readonly class HostGroupHealth
{
    /**
     * @param Collection<HostHealth> $hosts
     */
    public function __construct(
        public HostGroupId $hostGroupId,
        public string $name,
        public HostCounts $hostCounts,
        public Collection $hosts,
        public int $hostsOnStoppedPoller,
    ) {
        Assert::stringNotEmpty($name);
        Assert::greaterThanEq($hostCounts->total(), count($hosts), 'A host group cannot list more hosts than it has.');
        Assert::range($hostsOnStoppedPoller, 0, $hostCounts->total(), 'A host group cannot have more hosts on a stopped poller than it has.');
    }

    public function totalHosts(): int
    {
        return $this->hostCounts->total();
    }
}
