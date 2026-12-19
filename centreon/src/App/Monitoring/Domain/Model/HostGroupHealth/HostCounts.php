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

use Webmozart\Assert\Assert;

/**
 * How many hosts of a host group are of each colour: the colour of a host is critical when it is down or
 * unreachable, otherwise the status of its worst service in problem (critical, warning, unknown), otherwise
 * pending when the host is pending, otherwise ok. Whether a problem acknowledged or in downtime counts is the
 * caller's choice.
 */
final readonly class HostCounts
{
    public function __construct(
        public int $critical,
        public int $warning,
        public int $unknown,
        public int $pending,
        public int $okCount,
    ) {
        Assert::natural($critical);
        Assert::natural($warning);
        Assert::natural($unknown);
        Assert::natural($pending);
        Assert::natural($okCount);
    }

    public static function none(): self
    {
        return new self(critical: 0, warning: 0, unknown: 0, pending: 0, okCount: 0);
    }

    public function total(): int
    {
        return $this->critical + $this->warning + $this->unknown + $this->pending + $this->okCount;
    }
}
