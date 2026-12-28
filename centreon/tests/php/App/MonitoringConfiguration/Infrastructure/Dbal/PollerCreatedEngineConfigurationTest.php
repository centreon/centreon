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

use App\MonitoringConfiguration\Domain\Aggregate\EngineConfiguration\BrokerOptions;
use App\MonitoringConfiguration\Domain\Aggregate\EngineConfiguration\EngineConfiguration;
use App\MonitoringConfiguration\Domain\Aggregate\GlobalMacro\GlobalMacro;
use App\MonitoringConfiguration\Domain\Aggregate\Poller\BrokerInformation;
use App\MonitoringConfiguration\Domain\Aggregate\Poller\CentralAddress;
use App\MonitoringConfiguration\Domain\Aggregate\Poller\ConnectorConfiguration;
use App\MonitoringConfiguration\Domain\Aggregate\Poller\EngineInformation;
use App\MonitoringConfiguration\Domain\Aggregate\Poller\GorgoneConfiguration;
use App\MonitoringConfiguration\Domain\Aggregate\Poller\Poller;
use App\MonitoringConfiguration\Domain\Aggregate\Poller\PollerAddress;
use App\MonitoringConfiguration\Domain\Aggregate\Poller\PollerCommand;
use App\MonitoringConfiguration\Domain\Aggregate\Poller\PollerId;
use App\MonitoringConfiguration\Domain\Aggregate\Poller\PollerName;
use App\MonitoringConfiguration\Domain\Aggregate\Poller\PollerTypeEnum;
use App\MonitoringConfiguration\Domain\Aggregate\Poller\PollerUid;
use App\MonitoringConfiguration\Domain\Aggregate\Poller\TrapConfiguration;
use App\MonitoringConfiguration\Domain\Event\PollerCreated;
use App\MonitoringConfiguration\Domain\Repository\EngineConfigurationRepository;
use App\Shared\Domain\Aggregate\AggregateRoot;
use App\Shared\Domain\Collection;
use App\Shared\Domain\Event\EventBus;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Tests\App\Shared\ClearsInstalledPlatformRows;

final class PollerCreatedEngineConfigurationTest extends KernelTestCase
{
    use ClearsInstalledPlatformRows;

    private Connection $connection;

    private EventBus $eventBus;

    protected function setUp(): void
    {
        /** @var Connection $connection */
        $connection = self::getContainer()->get('doctrine.dbal.default_connection');
        $this->connection = $connection;

        /** @var EventBus $eventBus */
        $eventBus = self::getContainer()->get(EventBus::class);
        $this->eventBus = $eventBus;

        $this->clearInstalledPlatformRows($this->connection, 'cfg_resource_instance_relations', 'cfg_resource', 'nagios_server');

        $this->connection->insert('nagios_server', [
            'id' => 1,
            'name' => 'My Poller',
            'localhost' => '0',
            'ns_activate' => '1',
            'ns_ip_address' => '192.168.1.100',
            'uid' => 100000000000001,
        ]);
    }

    public function testPollerCreatedEventTriggersEngineConfigurationCreation(): void
    {
        $poller = $this->createPoller(1, 'My Poller');

        $this->eventBus->fire(new PollerCreated($poller, 1));

        $cfgNagios = $this->connection->fetchAssociative(
            'SELECT * FROM cfg_nagios WHERE nagios_server_id = :id',
            ['id' => 1],
        );

        self::assertIsArray($cfgNagios);
        self::assertSame('My Poller', $cfgNagios['nagios_name']);
        self::assertSame('1', $cfgNagios['nagios_activate']);
        self::assertSame('1', $cfgNagios['check_service_freshness']);
        self::assertSame('/etc/centreon-broker/my-poller-module.json', $cfgNagios['broker_module_cfg_file']);

        $cfgNagiosId = $cfgNagios['nagios_id'];

        $cfgLogger = $this->connection->fetchAssociative(
            'SELECT * FROM cfg_nagios_logger WHERE cfg_nagios_id = :id',
            ['id' => $cfgNagiosId],
        );

        self::assertIsArray($cfgLogger);
        self::assertSame('file', $cfgLogger['log_v2_logger']);
        self::assertSame('info', $cfgLogger['log_level_config']);
        self::assertSame('err', $cfgLogger['log_level_functions']);

        $cfgBrokerModule = $this->connection->fetchAssociative(
            'SELECT * FROM cfg_nagios_broker_module WHERE cfg_nagios_id = :id',
            ['id' => $cfgNagiosId],
        );

        self::assertIsArray($cfgBrokerModule);
        self::assertSame(BrokerOptions::MODULE_PATH, $cfgBrokerModule['broker_module']);
    }

    public function testPollerIsRolledBackWhenEngineConfigurationCreationFails(): void
    {
        self::getContainer()->set(
            EngineConfigurationRepository::class,
            new class () implements EngineConfigurationRepository {
                public function add(EngineConfiguration $engineConfiguration): void
                {
                    throw new \RuntimeException('Simulated engine configuration failure');
                }

                public function addMissingBrokerModule(string $module, Collection $pollerIds): void
                {
                }
            },
        );

        $this->connection->beginTransaction();

        try {
            $this->connection->insert('nagios_server', [
                'id' => 2,
                'name' => 'Rollback Test Poller',
                'localhost' => '0',
                'ns_activate' => '1',
                'ns_ip_address' => '192.168.1.200',
                'uid' => 100000000000002,
            ]);

            $poller = $this->createPoller(2, 'Rollback Test Poller');

            $this->eventBus->fire(new PollerCreated($poller, 1));

            $this->connection->commit();
            self::fail('Expected engine configuration creation to throw');
        } catch (\RuntimeException) {
            $this->connection->rollBack();
        }

        $pollerRow = $this->connection->fetchAssociative(
            'SELECT * FROM nagios_server WHERE id = :id',
            ['id' => 2],
        );
        self::assertFalse($pollerRow);

        $cfgNagiosRow = $this->connection->fetchAssociative(
            'SELECT * FROM cfg_nagios WHERE nagios_server_id = :id',
            ['id' => 2],
        );
        self::assertFalse($cfgNagiosRow);
    }

    private function createPoller(int $pollerId, string $pollerName): Poller
    {
        $poller = new Poller(
            id: null,
            name: new PollerName($pollerName),
            address: new PollerAddress('192.168.1.100'),
            // Required by the broker handler, which also listens to PollerCreated.
            centralAddress: new CentralAddress('10.0.0.1'),
            isCentral: false,
            isDefault: false,
            isActivated: true,
            pollerType: PollerTypeEnum::VM,
            uid: new PollerUid(123456789012345),
            globalMacros: new Collection([], GlobalMacro::class),
            gorgoneConfiguration: new GorgoneConfiguration(),
            engineInformation: new EngineInformation(),
            brokerInformation: new BrokerInformation(),
            connectorConfiguration: new ConnectorConfiguration(),
            trapConfiguration: new TrapConfiguration(),
            pollerCommands: new Collection([], PollerCommand::class),
        );

        $reflection = new \ReflectionProperty(AggregateRoot::class, 'id');
        $reflection->setAccessible(true);
        $reflection->setValue($poller, new PollerId($pollerId));

        return $poller;
    }
}
