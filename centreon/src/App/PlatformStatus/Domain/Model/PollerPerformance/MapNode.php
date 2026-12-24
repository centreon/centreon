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

namespace App\PlatformStatus\Domain\Model\PollerPerformance;

use App\MonitoringConfiguration\Domain\Aggregate\Poller\PollerId;

/**
 * A place the monitoring data goes through.
 */
final readonly class MapNode
{
    public function __construct(
        public string $id,
        public MapNodeKindEnum $kind,
        public string $name,
        public ?PollerId $pollerId = null,
        public ?int $brokerId = null,
    ) {
    }
}
