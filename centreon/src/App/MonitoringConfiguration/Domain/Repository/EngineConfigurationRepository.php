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

namespace App\MonitoringConfiguration\Domain\Repository;

use App\MonitoringConfiguration\Domain\Aggregate\EngineConfiguration\EngineConfiguration;
use App\MonitoringConfiguration\Domain\Aggregate\Poller\PollerId;
use App\MonitoringConfiguration\Domain\Exception\EngineConfigurationNotFoundException;
use App\Shared\Domain\Collection;

interface EngineConfigurationRepository
{
    public function add(EngineConfiguration $engineConfiguration): void;

    /**
     * Makes the engine of each poller load the module, unless it already does.
     *
     * @param Collection<PollerId> $pollerIds
     *
     * @throws EngineConfigurationNotFoundException when a poller has no engine configuration
     */
    public function addMissingBrokerModule(string $module, Collection $pollerIds): void;
}
