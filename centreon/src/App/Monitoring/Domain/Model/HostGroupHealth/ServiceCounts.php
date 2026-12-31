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
 * How many of the services of a host are in each status.
 */
final readonly class ServiceCounts
{
    public function __construct(
        public int $okCount,
        public int $pending,
        public ProblemCount $warning,
        public ProblemCount $critical,
        public ProblemCount $unknown,
    ) {
        Assert::natural($okCount);
        Assert::natural($pending);
    }

    public static function none(): self
    {
        return new self(okCount: 0, pending: 0, warning: ProblemCount::none(), critical: ProblemCount::none(), unknown: ProblemCount::none());
    }

    public function total(): int
    {
        return $this->okCount + $this->pending + $this->problems();
    }

    /**
     * The services in warning, critical or unknown, handled or not.
     */
    public function problems(): int
    {
        return $this->warning->total() + $this->critical->total() + $this->unknown->total();
    }
}
