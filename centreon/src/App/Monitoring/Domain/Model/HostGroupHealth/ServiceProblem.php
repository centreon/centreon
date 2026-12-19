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
 * A service of a host in warning, critical or unknown.
 */
final readonly class ServiceProblem
{
    public function __construct(
        public string $name,
        public ServiceStatusEnum $status,
        public bool $isAcknowledged,
        public bool $isInDowntime,
    ) {
        Assert::stringNotEmpty($name);
        Assert::true($status->isProblem(), 'A service problem is in warning, critical or unknown.');
    }

    /**
     * Whether someone already handles the problem: it is acknowledged or in a downtime.
     */
    public function isHandled(): bool
    {
        return $this->isAcknowledged || $this->isInDowntime;
    }
}
