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

use App\MonitoringConfiguration\Domain\Aggregate\HostGroup\HostGroupId;
use Webmozart\Assert\Assert;

/**
 * The health of a host group: its hosts, the most severe first, up to a limit, and how many hosts it has in all.
 */
final readonly class HostGroupHealth
{
    /**
     * @param list<HostHealth> $hosts
     */
    public function __construct(
        public HostGroupId $hostGroupId,
        public string $name,
        public int $totalHosts,
        public array $hosts,
    ) {
        Assert::stringNotEmpty($name);
        Assert::allIsInstanceOf($hosts, HostHealth::class);
        Assert::greaterThanEq($totalHosts, count($hosts), 'A host group cannot list more hosts than it has.');
    }
}
