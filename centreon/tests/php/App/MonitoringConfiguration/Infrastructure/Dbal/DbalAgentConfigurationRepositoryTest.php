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

namespace Tests\App\MonitoringConfiguration\Infrastructure\Dbal;

use App\MonitoringConfiguration\Domain\Aggregate\AgentConfiguration\AgentConfiguration;
use App\MonitoringConfiguration\Domain\Aggregate\AgentConfiguration\AgentConfigurationName;
use App\MonitoringConfiguration\Domain\Aggregate\AgentConfiguration\ConnectionModeEnum;
use App\MonitoringConfiguration\Domain\Aggregate\AgentConfiguration\TelegrafConfigurationParameters;
use App\MonitoringConfiguration\Domain\Aggregate\Poller\PollerId;
use App\MonitoringConfiguration\Domain\Exception\AgentConfigurationAlreadyExistsException;
use App\MonitoringConfiguration\Domain\Exception\AgentConfigurationNotFoundException;
use App\MonitoringConfiguration\Domain\Repository\AgentConfigurationRepository;
use App\Shared\Domain\Collection;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class DbalAgentConfigurationRepositoryTest extends KernelTestCase
{
    private AgentConfigurationRepository $repository;

    protected function setUp(): void
    {
        /** @var AgentConfigurationRepository $repository */
        $repository = self::getContainer()->get(AgentConfigurationRepository::class);

        $this->repository = $repository;
    }

    public function testItThrowsExceptionWhenPollerHasNoAgentConfiguration(): void
    {
        $this->expectException(AgentConfigurationNotFoundException::class);

        $this->repository->getByPollerId(new PollerId(99999));
    }

    public function testItRefusesANameTakenSinceItWasChecked(): void
    {
        $this->repository->add($this->telegraf('taken'));
        $other = $this->telegraf('other');
        $this->repository->add($other);

        $refusals = 0;
        $other->update(new AgentConfigurationName('taken'), $other->connectionMode, $other->configuration, $other->pollerIds);
        foreach ([fn () => $this->repository->add($this->telegraf('taken')), fn () => $this->repository->update($other)] as $save) {
            try {
                $save();
            } catch (AgentConfigurationAlreadyExistsException $exception) {
                self::assertSame(['name' => 'taken'], $exception->criteria);
                ++$refusals;
            }
        }
        self::assertSame(2, $refusals);
    }

    private function telegraf(string $name): AgentConfiguration
    {
        /** @var Connection $connection */
        $connection = self::getContainer()->get('doctrine.dbal.default_connection');
        $connection->insert('nagios_server', ['name' => $name, 'ns_ip_address' => '192.0.2.1', 'uid' => random_int(100000000000001, 999999999999999)]);

        return AgentConfiguration::create(
            new AgentConfigurationName($name),
            ConnectionModeEnum::SECURE,
            new TelegrafConfigurationParameters(['conf_server_port' => 1443]),
            new Collection([new PollerId((int) $connection->lastInsertId())], PollerId::class),
        );
    }
}
