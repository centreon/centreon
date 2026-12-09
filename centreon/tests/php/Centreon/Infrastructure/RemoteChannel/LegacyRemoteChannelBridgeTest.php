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

namespace Tests\Centreon\Infrastructure\RemoteChannel;

use Centreon\Domain\MonitoringServer\Exception\GorgoneDeliveryException;
use Centreon\Infrastructure\Gorgone\LegacyCommandException;
use Centreon\Infrastructure\RemoteChannel\LegacyRemoteChannelBridge;
use Core\RemoteChannel\Application\ConfigurationDeployerInterface;
use Core\RemoteChannel\Application\Repository\ReadPollerTargetRepositoryInterface;
use Core\RemoteChannel\Domain\Exception\RemoteChannelException;
use Core\RemoteChannel\Domain\Model\DeploymentAction;
use Core\RemoteChannel\Domain\Model\DispatchStatus;
use Core\RemoteChannel\Domain\Model\PollerTarget;
use Core\RemoteChannel\Domain\Model\RemoteChannel;
use PHPUnit\Framework\TestCase;

/**
 * MON-215450 D-26: remote_channel alone picks the transport, whatever poller_type and localhost.
 *
 * @covers \Centreon\Infrastructure\RemoteChannel\LegacyRemoteChannelBridge
 */
class LegacyRemoteChannelBridgeTest extends TestCase
{
    /** @var list<array{list<PollerTarget>, DeploymentAction, bool}> calls of the deployer */
    private array $deployments = [];

    public function testOnlyBrokerChannelPollersAreBrokerPollers(): void
    {
        $bridge = $this->createBridge([
            1 => $this->target(1, RemoteChannel::Broker),
            2 => $this->target(2, RemoteChannel::Gorgone),
        ]);

        $this->assertTrue($bridge->isBrokerPoller(1));
        $this->assertTrue($bridge->isBrokerPoller('1'));
        $this->assertFalse($bridge->isBrokerPoller(2));
        $this->assertFalse($bridge->isBrokerPoller(3));
    }

    public function testAPollerFoundByItsUidIsNotTakenForAnotherId(): void
    {
        // findByIdOrUid() also matches a uid: a target whose id differs is another poller
        $bridge = $this->createBridge([5 => $this->target(9, RemoteChannel::Broker)]);

        $this->assertFalse($bridge->isBrokerPoller(5));
    }

    public function testDeployToPollerDeploysTheBrokerPoller(): void
    {
        $bridge = $this->createBridge([1 => $this->target(1, RemoteChannel::Broker)]);

        $bridge->deployToPoller(1, DeploymentAction::None, true);

        $this->assertCount(1, $this->deployments);
        [$targets, $action, $withFiles] = $this->deployments[0];
        $this->assertSame([1], array_map(static fn (PollerTarget $target): int => $target->id, $targets));
        $this->assertSame(DeploymentAction::None, $action);
        $this->assertTrue($withFiles);
    }

    public function testDeployToPollerReportsTheBrokerFailureAsALegacyFailure(): void
    {
        $bridge = $this->createBridge(
            [1 => $this->target(1, RemoteChannel::Broker)],
            [1 => new RemoteChannelException('poller not connected', DispatchStatus::NotConnected)]
        );

        try {
            $bridge->deployToPoller(1, DeploymentAction::Reload, false);
            $this->fail('A failed deployment must throw');
        } catch (LegacyCommandException $exception) {
            $this->assertSame('poller not connected', $exception->getMessage());
            $this->assertSame(GorgoneDeliveryException::NODE_NOT_CONNECTED, $exception->getCode());
        }
    }

    public function testDeployToPollerRefusesAPollerOutsideTheBrokerChannel(): void
    {
        $bridge = $this->createBridge([2 => $this->target(2, RemoteChannel::Gorgone)]);

        $this->expectException(LegacyCommandException::class);
        try {
            $bridge->deployToPoller(2, DeploymentAction::Restart, false);
        } finally {
            $this->assertSame([], $this->deployments);
        }
    }

    /**
     * @param array<int, PollerTarget> $targets by key looked up
     * @param array<int, \Throwable> $failures by poller id, returned by the deployer
     */
    private function createBridge(array $targets, array $failures = []): LegacyRemoteChannelBridge
    {
        $repository = $this->createMock(ReadPollerTargetRepositoryInterface::class);
        $repository->method('findByIdOrUid')
            ->willReturnCallback(static fn (int|string $key): ?PollerTarget => $targets[(int) $key] ?? null);

        $deployer = $this->createMock(ConfigurationDeployerInterface::class);
        $deployer->method('deploy')->willReturnCallback(
            function (array $deployed, DeploymentAction $action, bool $withFiles) use ($failures): array {
                $this->deployments[] = [$deployed, $action, $withFiles];

                return $failures;
            }
        );

        return new LegacyRemoteChannelBridge($repository, $deployer);
    }

    private function target(int $id, RemoteChannel $channel): PollerTarget
    {
        return new PollerTarget($id, (string) (1000 + $id), 'poller-' . $id, $channel);
    }
}
