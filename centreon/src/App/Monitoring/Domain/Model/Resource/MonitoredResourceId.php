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

namespace App\Monitoring\Domain\Model\Resource;

use Webmozart\Assert\Assert;

/**
 * A host, or a service of a host, as the monitoring engine identifies it: by the pair of its host id and,
 * for a service, its service id.
 */
final readonly class MonitoredResourceId
{
    public function __construct(
        public int $hostId,
        public ?int $serviceId = null,
    ) {
        Assert::positiveInteger($hostId);
        Assert::nullOrPositiveInteger($serviceId);
    }

    public function isHost(): bool
    {
        return $this->serviceId === null;
    }
}
