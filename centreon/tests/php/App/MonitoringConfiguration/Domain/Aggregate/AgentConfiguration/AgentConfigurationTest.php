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

namespace Tests\App\MonitoringConfiguration\Domain\Aggregate\AgentConfiguration;

use App\MonitoringConfiguration\Domain\Aggregate\AgentConfiguration\AgentConfiguration;
use App\MonitoringConfiguration\Domain\Aggregate\AgentConfiguration\AgentConfigurationName;
use App\MonitoringConfiguration\Domain\Aggregate\AgentConfiguration\ConnectionModeEnum;
use App\MonitoringConfiguration\Domain\Aggregate\AgentConfiguration\TelegrafConfigurationParameters;
use App\MonitoringConfiguration\Domain\Aggregate\Poller\PollerId;
use App\Shared\Domain\Collection;
use PHPUnit\Framework\TestCase;

final class AgentConfigurationTest extends TestCase
{
    public function testItNeedsAPoller(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        $this->create();
    }

    public function testItUnlinksAPoller(): void
    {
        $agentConfiguration = $this->create(2, 3);

        $agentConfiguration->unlinkPoller(new PollerId(2));

        self::assertFalse($agentConfiguration->isLinkedTo(new PollerId(2)));
        self::assertTrue($agentConfiguration->isLinkedTo(new PollerId(3)));
    }

    public function testItNeverUnlinksItsLastPoller(): void
    {
        $agentConfiguration = $this->create(2);

        $this->expectException(\InvalidArgumentException::class);

        $agentConfiguration->unlinkPoller(new PollerId(2));
    }

    public function testItNeverUnlinksAPollerThatIsNotLinked(): void
    {
        $agentConfiguration = $this->create(2, 3);

        $this->expectException(\InvalidArgumentException::class);

        $agentConfiguration->unlinkPoller(new PollerId(4));
    }

    private function create(int ...$pollerIds): AgentConfiguration
    {
        return AgentConfiguration::create(
            new AgentConfigurationName('agents'),
            ConnectionModeEnum::SECURE,
            new TelegrafConfigurationParameters([
                'conf_server_port' => 1443,
                'conf_certificate' => null,
                'conf_private_key' => null,
                'otel_public_certificate' => null,
                'otel_ca_certificate' => null,
                'otel_private_key' => null,
            ]),
            new Collection(array_map(static fn (int $id): PollerId => new PollerId($id), array_values($pollerIds)), PollerId::class),
        );
    }
}
