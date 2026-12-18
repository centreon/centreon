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

namespace Tests\Centreon\Domain\MonitoringServer\UseCase;

use Centreon\Domain\Contact\Interfaces\ContactInterface;
use Centreon\Domain\Exception\TimeoutException;
use Centreon\Domain\MonitoringServer\Exception\ConfigurationMonitoringServerException;
use Centreon\Domain\MonitoringServer\Interfaces\MonitoringServerConfigurationRepositoryInterface;
use Centreon\Domain\MonitoringServer\Interfaces\MonitoringServerRepositoryInterface;
use Centreon\Domain\MonitoringServer\MonitoringServer;
use Centreon\Domain\MonitoringServer\UseCase\GenerateAllConfigurations;
use Centreon\Domain\Repository\RepositoryException;
use Core\Security\AccessGroup\Application\Repository\ReadAccessGroupRepositoryInterface;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

class GenerateAllConfigurationsTest extends TestCase
{
    /** @var MonitoringServerRepositoryInterface&MockObject */
    private $monitoringServerRepository;

    /** @var MonitoringServerConfigurationRepositoryInterface&MockObject */
    private $monitoringServerConfigurationRepository;

    /** @var ReadAccessGroupRepositoryInterface&MockObject */
    private $readAccessGroupRepository;

    /** @var ContactInterface&MockObject */
    private $contact;

    protected function setUp(): void
    {
        $this->monitoringServerRepository = $this->createMock(MonitoringServerRepositoryInterface::class);
        $this->monitoringServerConfigurationRepository
            = $this->createMock(MonitoringServerConfigurationRepositoryInterface::class);
        $this->readAccessGroupRepository = $this->createMock(ReadAccessGroupRepositoryInterface::class);
        $this->contact = $this->createMock(ContactInterface::class);
    }

    public function testErrorRetrievingMonitoringServersException(): void
    {
        $this->contact
            ->expects($this->any())
            ->method('hasTopologyRole')
            ->willReturn(true);

        $this->contact
            ->expects($this->any())
            ->method('isAdmin')
            ->willReturn(true);

        $exception = new \Exception();
        $this->monitoringServerRepository
            ->expects($this->once())
            ->method('findServersWithoutRequestParameters')
            ->willThrowException($exception);

        $this->expectException(ConfigurationMonitoringServerException::class);
        $this->expectExceptionMessage(
            ConfigurationMonitoringServerException::errorRetrievingMonitoringServers($exception)->getMessage()
        );
        $useCase = new GenerateAllConfigurations(
            $this->monitoringServerRepository,
            $this->monitoringServerConfigurationRepository,
            $this->readAccessGroupRepository,
            $this->contact
        );
        $useCase->execute();
    }

    public function testErrorAccessDeniedException(): void
    {
        $this->contact
            ->expects($this->any())
            ->method('hasTopologyRole')
            ->willReturn(false);

        $exception = new AccessDeniedException(
            'Insufficient rights (required: ROLE_CONFIGURATION_MONITORING_SERVER_READ or ROLE_CONFIGURATION_MONITORING_SERVER_READ_WRITE)'
        );

        $this->expectException(AccessDeniedException::class);
        $this->expectExceptionMessage(
            $exception->getMessage()
        );
        $useCase = new GenerateAllConfigurations(
            $this->monitoringServerRepository,
            $this->monitoringServerConfigurationRepository,
            $this->readAccessGroupRepository,
            $this->contact
        );
        $useCase->execute();
    }

    public function testErrorOnGeneration(): void
    {
        $this->contact
            ->expects($this->any())
            ->method('hasTopologyRole')
            ->willReturn(true);

        $this->contact
            ->expects($this->any())
            ->method('isAdmin')
            ->willReturn(true);

        $monitoringServers = [
            (new MonitoringServer())->setId(1),
            (new MonitoringServer())->setId(2),
            (new MonitoringServer())->setId(3),
        ];

        $this->monitoringServerRepository
            ->expects($this->once())
            ->method('findServersWithoutRequestParameters')
            ->willReturn($monitoringServers);

        $this->monitoringServerConfigurationRepository
            ->expects($this->once())
            ->method('generateAndMoveConfigurations')
            ->with([1, 2, 3])
            ->willReturn([
                3 => new RepositoryException('Move failed'),
                1 => new RepositoryException('Generation failed'),
            ]);

        $useCase = new GenerateAllConfigurations(
            $this->monitoringServerRepository,
            $this->monitoringServerConfigurationRepository,
            $this->readAccessGroupRepository,
            $this->contact
        );

        $this->expectException(ConfigurationMonitoringServerException::class);
        $this->expectExceptionMessage(ConfigurationMonitoringServerException::errorOnGenerations([
            1 => 'Generation failed',
            3 => 'Move failed',
        ])->getMessage());
        $useCase->execute();
    }

    public function testErrorsAreNotHiddenByATimeoutOnAnotherServer(): void
    {
        $this->contact
            ->expects($this->any())
            ->method('isAdmin')
            ->willReturn(true);

        $this->monitoringServerRepository
            ->expects($this->once())
            ->method('findServersWithoutRequestParameters')
            ->willReturn([(new MonitoringServer())->setId(1), (new MonitoringServer())->setId(2)]);

        $this->monitoringServerConfigurationRepository
            ->expects($this->once())
            ->method('generateAndMoveConfigurations')
            ->willReturn([
                1 => new RepositoryException('Generation failed'),
                2 => new TimeoutException('Timeout reached'),
            ]);

        $useCase = new GenerateAllConfigurations(
            $this->monitoringServerRepository,
            $this->monitoringServerConfigurationRepository,
            $this->readAccessGroupRepository,
            $this->contact
        );

        $this->expectException(ConfigurationMonitoringServerException::class);
        $this->expectExceptionMessage(ConfigurationMonitoringServerException::errorOnGenerations([
            1 => 'Generation failed',
            2 => 'Timeout reached',
        ])->getMessage());
        $useCase->execute();
    }

    public function testTimeoutOnGeneration(): void
    {
        $this->contact
            ->expects($this->any())
            ->method('isAdmin')
            ->willReturn(true);

        $this->monitoringServerRepository
            ->expects($this->once())
            ->method('findServersWithoutRequestParameters')
            ->willReturn([(new MonitoringServer())->setId(1), (new MonitoringServer())->setId(2)]);

        $this->monitoringServerConfigurationRepository
            ->expects($this->once())
            ->method('generateAndMoveConfigurations')
            ->willReturn([
                2 => new TimeoutException('Idle timeout reached'),
                1 => new TimeoutException('Timeout reached'),
            ]);

        $useCase = new GenerateAllConfigurations(
            $this->monitoringServerRepository,
            $this->monitoringServerConfigurationRepository,
            $this->readAccessGroupRepository,
            $this->contact
        );

        $this->expectException(TimeoutException::class);
        $this->expectExceptionMessage(ConfigurationMonitoringServerException::timeoutOnServers([
            1 => 'Timeout reached',
            2 => 'Idle timeout reached',
        ])->getMessage());
        $useCase->execute();
    }

    public function testDisabledServersAreNotExported(): void
    {
        $this->contact
            ->expects($this->any())
            ->method('isAdmin')
            ->willReturn(true);

        $this->monitoringServerRepository
            ->expects($this->once())
            ->method('findServersWithoutRequestParameters')
            ->willReturn([
                (new MonitoringServer())->setId(1),
                (new MonitoringServer())->setId(2)->setActivate(false),
                (new MonitoringServer())->setId(3),
            ]);

        $this->monitoringServerConfigurationRepository
            ->expects($this->once())
            ->method('generateAndMoveConfigurations')
            ->with([1, 3])
            ->willReturn([]);

        $useCase = new GenerateAllConfigurations(
            $this->monitoringServerRepository,
            $this->monitoringServerConfigurationRepository,
            $this->readAccessGroupRepository,
            $this->contact
        );

        $useCase->execute();
    }

    public function testLdapContactGroupsAreSyncedBeforeTheGeneration(): void
    {
        $this->givenAdminWithServers([(new MonitoringServer())->setId(1)]);
        $calls = [];
        $this->monitoringServerConfigurationRepository
            ->expects($this->once())
            ->method('synchronizeLdapContactGroups')
            ->willReturnCallback(function () use (&$calls): void {
                $calls[] = 'sync';
            });
        $this->monitoringServerConfigurationRepository
            ->expects($this->once())
            ->method('generateAndMoveConfigurations')
            ->willReturnCallback(function () use (&$calls): array {
                $calls[] = 'generate';

                return [];
            });

        $this->createUseCase()->execute();

        $this->assertSame(['sync', 'generate'], $calls);
    }

    public function testLdapSyncFailureStopsTheExport(): void
    {
        $this->givenAdminWithServers([(new MonitoringServer())->setId(1)]);
        $this->monitoringServerConfigurationRepository
            ->method('synchronizeLdapContactGroups')
            ->willThrowException(new RepositoryException('LDAP down'));
        $this->monitoringServerConfigurationRepository
            ->expects($this->never())
            ->method('generateAndMoveConfigurations');

        $this->expectException(ConfigurationMonitoringServerException::class);
        $this->expectExceptionMessage('LDAP contact groups synchronization error: LDAP down');
        $this->createUseCase()->execute();
    }

    public function testLdapSyncTimeoutIsReportedAsTimeout(): void
    {
        $this->givenAdminWithServers([(new MonitoringServer())->setId(1)]);
        $this->monitoringServerConfigurationRepository
            ->method('synchronizeLdapContactGroups')
            ->willThrowException(new TimeoutException('Idle timeout reached'));

        $this->expectException(TimeoutException::class);
        $this->createUseCase()->execute();
    }

    public function testNoLdapSyncWithoutServerToExport(): void
    {
        $this->givenAdminWithServers([]);
        $this->monitoringServerConfigurationRepository
            ->expects($this->never())
            ->method('synchronizeLdapContactGroups');

        $this->createUseCase()->execute();
    }

    public function testSuccess(): void
    {
        $this->contact
            ->expects($this->any())
            ->method('hasTopologyRole')
            ->willReturn(true);

        $this->contact
            ->expects($this->any())
            ->method('isAdmin')
            ->willReturn(true);

        $monitoringServer = (new MonitoringServer())->setId(1);
        $monitoringServers = [$monitoringServer];
        $this->monitoringServerRepository
            ->expects($this->once())
            ->method('findServersWithoutRequestParameters')
            ->willReturn($monitoringServers);

        $this->monitoringServerConfigurationRepository
            ->expects($this->once())
            ->method('generateAndMoveConfigurations')
            ->with([$monitoringServer->getId()])
            ->willReturn([]);

        $useCase = new GenerateAllConfigurations(
            $this->monitoringServerRepository,
            $this->monitoringServerConfigurationRepository,
            $this->readAccessGroupRepository,
            $this->contact
        );

        $useCase->execute();
    }

    public function testSuccessNonAdmin(): void
    {
        $this->contact
            ->expects($this->any())
            ->method('hasTopologyRole')
            ->willReturn(true);

        $this->contact
            ->expects($this->any())
            ->method('isAdmin')
            ->willReturn(false);

        $monitoringServer = (new MonitoringServer())->setId(1);
        $monitoringServers = [$monitoringServer];
        $this->monitoringServerRepository
            ->expects($this->once())
            ->method('findAllServersWithAccessGroups')
            ->willReturn($monitoringServers);

        $this->monitoringServerConfigurationRepository
            ->expects($this->once())
            ->method('generateAndMoveConfigurations')
            ->with([$monitoringServer->getId()])
            ->willReturn([]);

        $useCase = new GenerateAllConfigurations(
            $this->monitoringServerRepository,
            $this->monitoringServerConfigurationRepository,
            $this->readAccessGroupRepository,
            $this->contact
        );

        $useCase->execute();
    }

    /**
     * @param MonitoringServer[] $monitoringServers
     */
    private function givenAdminWithServers(array $monitoringServers): void
    {
        $this->contact->method('isAdmin')->willReturn(true);
        $this->monitoringServerRepository
            ->method('findServersWithoutRequestParameters')
            ->willReturn($monitoringServers);
    }

    private function createUseCase(): GenerateAllConfigurations
    {
        return new GenerateAllConfigurations(
            $this->monitoringServerRepository,
            $this->monitoringServerConfigurationRepository,
            $this->readAccessGroupRepository,
            $this->contact
        );
    }
}
