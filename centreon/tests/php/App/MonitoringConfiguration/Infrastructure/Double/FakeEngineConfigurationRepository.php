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

namespace Tests\App\MonitoringConfiguration\Infrastructure\Double;

use App\MonitoringConfiguration\Domain\Aggregate\EngineConfiguration\EngineConfiguration;
use App\MonitoringConfiguration\Domain\Aggregate\EngineConfiguration\EngineConfigurationId;
use App\MonitoringConfiguration\Domain\Aggregate\Poller\PollerId;
use App\MonitoringConfiguration\Domain\Repository\EngineConfigurationRepository;
use App\Shared\Domain\Aggregate\AggregateRoot;
use App\Shared\Domain\Collection;

final class FakeEngineConfigurationRepository implements EngineConfigurationRepository
{
    /** @var array<int, EngineConfiguration> */
    public array $engineConfigurations = [];

    /** @var list<array{module: string, pollerIds: list<int>}> what each addMissingBrokerModule() call received */
    public array $brokerModules = [];

    public function add(EngineConfiguration $engineConfiguration): void
    {
        do {
            $engineConfigurationId = mt_rand();
        } while (isset($this->engineConfigurations[$engineConfigurationId]));

        $reflection = new \ReflectionProperty(AggregateRoot::class, 'id');
        $reflection->setAccessible(true);
        $reflection->setValue($engineConfiguration, new EngineConfigurationId($engineConfigurationId));

        $this->engineConfigurations[$engineConfigurationId] = $engineConfiguration;
    }

    public function addMissingBrokerModule(string $module, Collection $pollerIds): void
    {
        $this->brokerModules[] = [
            'module' => $module,
            'pollerIds' => array_values(array_map(static fn (PollerId $id): int => $id->value, $pollerIds->toArray())),
        ];
    }
}
