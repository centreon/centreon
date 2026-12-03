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

namespace Tests\App\ActivityLogging\Infrastructure\Dbal;

use App\ActivityLogging\Domain\Aggregate\ServiceParent;
use App\ActivityLogging\Domain\Aggregate\ServiceParentTypeEnum;
use App\ActivityLogging\Domain\Aggregate\TargetId;
use App\ActivityLogging\Domain\Aggregate\TargetName;
use App\ActivityLogging\Infrastructure\Dbal\DbalServiceParentRepository;
use App\ActivityLogging\Infrastructure\Dbal\StoredNameDecoder;
use App\MonitoringConfiguration\Domain\Aggregate\Host\HostId;
use App\MonitoringConfiguration\Domain\Aggregate\HostGroup\HostGroupId;
use App\Shared\Domain\Collection;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class DbalServiceParentRepositoryTest extends KernelTestCase
{
    private Connection $connection;

    private DbalServiceParentRepository $repository;

    /** @var list<int> */
    private array $usedIds = [];

    protected function setUp(): void
    {
        /** @var Connection $connection */
        $connection = self::getContainer()->get('doctrine.dbal.realtime_connection');
        $this->connection = $connection;

        $this->repository = new DbalServiceParentRepository($connection, new StoredNameDecoder());
    }

    public function testItReadsTheLatestParentRecordOfEachService(): void
    {
        [$hostGroupsLast, $sameDateHostWins, $srcAppWriter, $noParent, $notLogged] = $this->newIds(5);

        $this->insertLog($hostGroupsLast, 'service', 100, fields: ['service_hPars' => '1,2']);
        $this->insertLog($hostGroupsLast, 'service', 200, fields: ['service_hPars' => '', 'service_hgPars' => '5,6']);
        $this->insertLog($hostGroupsLast, 'service', 300, fields: ['service_description' => 'renamed']);
        $this->insertLog($hostGroupsLast, 'service', 400, action: 'unknown', fields: ['service_hPars' => '9']);
        $this->insertLog($hostGroupsLast, 'host', 500, fields: ['service_hPars' => '9']);

        $this->insertLog($sameDateHostWins, 'service', 100, fields: ['hostId' => '3']);
        $this->insertLog($sameDateHostWins, 'service', 100, fields: ['service_hgPars' => '7', 'service_hPars' => '4']);

        $this->insertLog($srcAppWriter, 'service', 100, fields: ['host_id' => '8']);

        $this->insertLog($noParent, 'service', 100, fields: ['service_description' => 'cpu']);

        $parents = $this->repository->findLatestParents(new Collection(
            array_map(static fn (int $id): TargetId => new TargetId($id), [$hostGroupsLast, $sameDateHostWins, $srcAppWriter, $noParent, $notLogged]),
            TargetId::class,
        ));

        self::assertEquals(
            [
                $hostGroupsLast => new ServiceParent(ServiceParentTypeEnum::HostGroup, [5, 6]),
                $sameDateHostWins => new ServiceParent(ServiceParentTypeEnum::Host, [4]),
                $srcAppWriter => new ServiceParent(ServiceParentTypeEnum::Host, [8]),
            ],
            $parents->toArray(),
        );
    }

    public function testItNamesHostsFromTheirLatestLogThenFromRealtime(): void
    {
        [$renamed, $realtimeOnly, $loggedAndRealtime, $unknown] = $this->newIds(4);

        $this->insertLog($renamed, 'host', 100, name: 'old');
        $this->insertLog($renamed, 'host', 200, name: 'new#S#name');
        $this->insertLog($renamed, 'service', 300, name: 'a service');
        $this->insertRealtimeHost($realtimeOnly, 'realtime-name');
        $this->insertLog($loggedAndRealtime, 'host', 100, name: 'logged');
        $this->insertRealtimeHost($loggedAndRealtime, 'realtime');

        $names = $this->repository->findStoredHostNames(new Collection(
            array_map(static fn (int $id): HostId => new HostId($id), [$renamed, $realtimeOnly, $loggedAndRealtime, $unknown]),
            HostId::class,
        ));

        self::assertEquals(
            [
                $renamed => new TargetName('new/name'),
                $realtimeOnly => new TargetName('realtime-name'),
                $loggedAndRealtime => new TargetName('logged'),
            ],
            $names->toArray(),
        );
    }

    public function testItNamesDeletedHostGroupsFromTheirLatestLog(): void
    {
        [$renamed, $unknown] = $this->newIds(2);

        $this->insertLog($renamed, 'hostgroup', 100, name: 'old');
        $this->insertLog($renamed, 'hostgroup', 200, name: 'R&amp;D');
        $this->insertLog($renamed, 'service', 300, name: 'a service');
        $this->insertLog($unknown, 'service', 100, name: 'a service');

        $names = $this->repository->findStoredHostGroupNames(new Collection(
            array_map(static fn (int $id): HostGroupId => new HostGroupId($id), [$renamed, $unknown]),
            HostGroupId::class,
        ));

        self::assertEquals([$renamed => new TargetName('R&D')], $names->toArray());
    }

    /**
     * Ids far above what the fixtures of the test database use, distinct within a test.
     *
     * @return list<int>
     */
    private function newIds(int $count): array
    {
        $ids = [];
        while (count($ids) < $count) {
            $id = random_int(1_000_000_000, 2_000_000_000);
            if (! in_array($id, $this->usedIds, true)) {
                $this->usedIds[] = $id;
                $ids[] = $id;
            }
        }

        return $ids;
    }

    /**
     * @param array<string, string> $fields
     */
    private function insertLog(int $objectId, string $type, int $date, string $name = 'name', string $action = 'c', array $fields = []): void
    {
        $this->connection->insert('log_action', [
            'action_log_date' => $date,
            'object_type' => $type,
            'object_id' => $objectId,
            'object_name' => $name,
            'action_type' => $action,
            'log_contact_id' => 1,
        ]);
        $logId = (int) $this->connection->lastInsertId();

        foreach ($fields as $fieldName => $value) {
            $this->connection->insert('log_action_modification', [
                'field_name' => $fieldName,
                'field_value' => $value,
                'action_log_id' => $logId,
            ]);
        }
    }

    private function insertRealtimeHost(int $hostId, string $name): void
    {
        [$instanceId] = $this->newIds(1);
        $this->connection->insert('instances', ['instance_id' => $instanceId, 'name' => 'poller']);
        $this->connection->insert('hosts', ['host_id' => $hostId, 'name' => $name, 'instance_id' => $instanceId]);
    }
}
