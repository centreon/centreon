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

namespace App\MonitoringConfiguration\Application\Command;

use App\MonitoringConfiguration\Domain\Aggregate\AgentConfiguration\AgentConfigurationId;
use App\MonitoringConfiguration\Domain\Aggregate\Poller\PollerId;
use App\Security\Domain\Aggregate\ActingUser;
use App\Shared\Domain\Collection;

final readonly class UnlinkAgentConfigurationPollerCommand
{
    /**
     * @param Collection<PollerId> $linkedPollerIds the pollers of the configuration when the command is sent, locked before it is read
     * @param bool $mayManageCentral whether the actor may change a configuration linked to the central server
     */
    public function __construct(
        public AgentConfigurationId $id,
        public PollerId $pollerId,
        public ActingUser $actor,
        public Collection $linkedPollerIds,
        public bool $mayManageCentral = false,
    ) {
    }
}
