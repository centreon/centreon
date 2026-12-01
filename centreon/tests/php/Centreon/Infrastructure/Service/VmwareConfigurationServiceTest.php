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

namespace Tests\Centreon\Infrastructure\Service;

use Centreon\Infrastructure\Gorgone\LegacyCommandSender;
use Centreon\Infrastructure\RemoteChannel\LegacyRemoteChannelBridge;
use Centreon\Infrastructure\Service\VmwareConfigurationService;
use Core\MonitoringServer\Application\Repository\WriteMonitoringServerRepositoryInterface;
use PHPUnit\Framework\TestCase;

/**
 * @covers \Centreon\Infrastructure\Service\VmwareConfigurationService
 */
class VmwareConfigurationServiceTest extends TestCase
{
    public function testABrokerChannelPollerIsSkippedAndKeepsItsChangeFlag(): void
    {
        // MON-215450 D-26: checked before poller_type, even for a containerized (docker) poller
        $repository = $this->createMock(WriteMonitoringServerRepositoryInterface::class);
        $repository->expects($this->never())->method('resetVmwareConfigurationChange');
        $repository->expects($this->never())->method('notifyVmwareConfigurationChange');

        $sender = $this->createMock(LegacyCommandSender::class);
        $sender->expects($this->never())->method('isContainerized');
        $sender->expects($this->never())->method('sendCommand');

        $service = new VmwareConfigurationService($repository, $sender, $this->bridge(true));

        $service->restartIfConfigurationChanged(1, true);
    }

    public function testAContainerizedGorgonePollerStillGetsTheRestartThroughGorgone(): void
    {
        $repository = $this->createMock(WriteMonitoringServerRepositoryInterface::class);
        $repository->method('resetVmwareConfigurationChange')->willReturn(true);

        $sender = $this->createMock(LegacyCommandSender::class);
        $sender->method('isContainerized')->willReturn(true);
        $sender->expects($this->once())->method('sendCommand')->with('VMWARERESTART', 3);

        $service = new VmwareConfigurationService($repository, $sender, $this->bridge(false));

        $service->restartIfConfigurationChanged(3, false);
    }

    public function testNothingIsSentWithoutAConfigurationChange(): void
    {
        $repository = $this->createMock(WriteMonitoringServerRepositoryInterface::class);
        $repository->method('resetVmwareConfigurationChange')->willReturn(false);

        $sender = $this->createMock(LegacyCommandSender::class);
        $sender->expects($this->never())->method('sendCommand');

        $service = new VmwareConfigurationService($repository, $sender, $this->bridge(false));

        $service->restartIfConfigurationChanged(3, false);
    }

    private function bridge(bool $isBrokerPoller): LegacyRemoteChannelBridge
    {
        $bridge = $this->createMock(LegacyRemoteChannelBridge::class);
        $bridge->method('isBrokerPoller')->willReturn($isBrokerPoller);

        return $bridge;
    }
}
