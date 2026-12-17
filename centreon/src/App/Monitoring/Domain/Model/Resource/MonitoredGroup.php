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
 * A host group, a service group or a poller, as the broker stored it in the real-time database: a set of
 * resources a downtime can be scheduled on at once.
 */
final readonly class MonitoredGroup
{
    public function __construct(
        public int $id,
        public string $name,
    ) {
        Assert::positiveInteger($id);
    }
}
