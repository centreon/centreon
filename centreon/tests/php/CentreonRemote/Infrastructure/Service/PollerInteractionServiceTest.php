<?php

/*
 * Copyright 2005 - 2026 Centreon (https://www.centreon.com/)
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

namespace Tests\CentreonRemote\Infrastructure\Service;

use Centreon\Infrastructure\Gorgone\LegacyCommandException;
use Centreon\Infrastructure\RemoteChannel\LegacyRemoteChannelBridge;
use CentreonRemote\Infrastructure\Service\PollerInteractionService;
use Core\RemoteChannel\Domain\Model\DeploymentAction;
use Core\RemoteChannel\Domain\Model\PollerTarget;
use Core\RemoteChannel\Domain\Model\RemoteChannel;
use PHPUnit\Framework\TestCase;

/**
 * MON-215450 D-26: the broker-channel pollers are deployed through the central broker before the
 * Gorgone/centcore/local path, which only gets the other pollers.
 *
 * @covers \CentreonRemote\Infrastructure\Service\PollerInteractionService
 */
class PollerInteractionServiceTest extends TestCase
{
    public function testBrokerPollersAreDeployedAndTheOthersAreLeftToTheLegacyPath(): void
    {
        $brokerPollers = [1 => $this->target(1), 4 => $this->target(4)];
        $bridge = $this->createMock(LegacyRemoteChannelBridge::class);
        $bridge->method('findBrokerPollers')->with([1, 2, 4])->willReturn($brokerPollers);
        $bridge->expects($this->once())
            ->method('deploy')
            ->with($brokerPollers, DeploymentAction::Restart, false)
            ->willReturn([4 => new LegacyCommandException('poller-4 not connected')]);

        [$legacy, $deployed, $failures] = $this->deployBrokerPollers(
            $bridge,
            [1, 2, 4],
            DeploymentAction::Restart,
            false
        );

        $this->assertSame([2], $legacy);
        $this->assertSame([1], $deployed);
        $this->assertSame(['poller-4 not connected'], $failures);
    }

    public function testWithoutBrokerPollersEveryPollerIsLeftToTheLegacyPath(): void
    {
        $bridge = $this->createMock(LegacyRemoteChannelBridge::class);
        $bridge->method('findBrokerPollers')->willReturn([]);
        $bridge->method('deploy')->willReturn([]);

        $this->assertSame(
            [[2, 3], [], []],
            $this->deployBrokerPollers($bridge, ['2', '3'], DeploymentAction::None, true)
        );
    }

    /**
     * @param array<int|string> $pollerIds
     *
     * @return array{list<int>, list<int>, list<string>}
     */
    private function deployBrokerPollers(
        LegacyRemoteChannelBridge $bridge,
        array $pollerIds,
        DeploymentAction $action,
        bool $withFiles,
    ): array {
        $class = new \ReflectionClass(PollerInteractionService::class);
        // The constructor needs the legacy DI container and the global $centreon session
        $service = $class->newInstanceWithoutConstructor();
        $class->getProperty('remoteChannelBridge')->setValue($service, $bridge);

        /** @var array{list<int>, list<int>, list<string>} $result */
        $result = $class->getMethod('deployBrokerPollers')->invoke($service, $pollerIds, $action, $withFiles);

        return $result;
    }

    private function target(int $id): PollerTarget
    {
        return new PollerTarget($id, (string) (1000 + $id), 'poller-' . $id, RemoteChannel::Broker);
    }
}
