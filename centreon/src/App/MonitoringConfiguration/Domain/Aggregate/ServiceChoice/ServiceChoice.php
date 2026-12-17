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

namespace App\MonitoringConfiguration\Domain\Aggregate\ServiceChoice;

use App\MonitoringConfiguration\Domain\Aggregate\Host\HostId;
use App\MonitoringConfiguration\Domain\Aggregate\Service\ServiceId;
use Webmozart\Assert\Assert;

/**
 * A regular service as offered in a selector, on one of the hosts it is directly linked to, with the raw stored
 * names. Never written back.
 */
final readonly class ServiceChoice
{
    public function __construct(
        public ServiceId $id,
        public string $name,
        public HostId $hostId,
        public string $hostName,
    ) {
        // notEmpty() relies on empty(), which would wrongly reject a legitimate name of "0"
        Assert::stringNotEmpty($name);
        Assert::stringNotEmpty($hostName);
    }
}
