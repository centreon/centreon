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

namespace Tests\Core\Integration\Notification\Infrastructure\Repository;

use Centreon\Infrastructure\DatabaseConnection;
use Core\Notification\Domain\Model\{HostEvent, NotifiableHost};
use Core\Notification\Infrastructure\Repository\{DbReadNotifiableResourceRepository, HostGroupRequestProvider};
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Which hosts of a rule's host group are notifiable is decided in SQL.
 *
 * Run inside the Docker container:
 *   docker exec centreon-app bash -c "cd /usr/share/centreon && vendor/bin/phpunit -c phpunit.core-integration.xml --filter DbReadNotifiableResourceRepositoryIntegrationTest"
 */
final class DbReadNotifiableResourceRepositoryIntegrationTest extends KernelTestCase
{
    private DatabaseConnection $db;

    protected function setUp(): void
    {
        /** @var DatabaseConnection $db */
        $db = self::getContainer()->get(DatabaseConnection::class);
        $this->db = $db;
        $this->db->startTransaction();
    }

    protected function tearDown(): void
    {
        if ($this->db->inTransaction()) {
            $this->db->rollBackTransaction();
        }
        parent::tearDown();
    }

    public function testAHostWithoutServicesIsNotifiableWithItsHostEvents(): void
    {
        $hostGroupId = $this->insert("INSERT INTO hostgroup (hg_name) VALUES ('notifiable-group')");
        $hostWithService = $this->createHostInGroup('with-service', $hostGroupId);
        $hostWithoutService = $this->createHostInGroup('without-service', $hostGroupId);
        $serviceId = $this->insert("INSERT INTO service (service_description, service_register) VALUES ('Ping', '1')");
        $this->insert(
            "INSERT INTO host_service_relation (host_host_id, service_service_id) VALUES ({$hostWithService}, {$serviceId})"
        );

        // 2 is Down for a host, 4 is Critical for a service
        $notificationId = $this->createNotification($hostGroupId, hostEvents: 2, serviceEvents: 4);

        $hosts = $this->findHosts($notificationId);

        self::assertSame([$hostWithService, $hostWithoutService], array_keys($hosts));
        self::assertSame([HostEvent::Down], $hosts[$hostWithoutService]->getEvents());
        self::assertSame([], $hosts[$hostWithoutService]->getServices());
        self::assertCount(1, $hosts[$hostWithService]->getServices());
    }

    public function testARuleWithoutHostEventsLeavesOutAHostWithoutServices(): void
    {
        $hostGroupId = $this->insert("INSERT INTO hostgroup (hg_name) VALUES ('notifiable-group')");
        $hostWithService = $this->createHostInGroup('with-service', $hostGroupId);
        $this->createHostInGroup('without-service', $hostGroupId);
        $serviceId = $this->insert("INSERT INTO service (service_description, service_register) VALUES ('Ping', '1')");
        $this->insert(
            "INSERT INTO host_service_relation (host_host_id, service_service_id) VALUES ({$hostWithService}, {$serviceId})"
        );

        $notificationId = $this->createNotification($hostGroupId, hostEvents: 0, serviceEvents: 4);

        self::assertSame([$hostWithService], array_keys($this->findHosts($notificationId)));
    }

    private function createHostInGroup(string $name, int $hostGroupId): int
    {
        $hostId = $this->insert("INSERT INTO host (host_name, host_register) VALUES ('{$name}', '1')");
        $this->insert(
            "INSERT INTO hostgroup_relation (hostgroup_hg_id, host_host_id) VALUES ({$hostGroupId}, {$hostId})"
        );

        return $hostId;
    }

    private function createNotification(int $hostGroupId, int $hostEvents, int $serviceEvents): int
    {
        $timePeriodId = $this->insert("INSERT INTO timeperiod (tp_name, tp_alias) VALUES ('always', 'always')");
        $notificationId = $this->insert(
            'INSERT INTO notification (name, timeperiod_id, hostgroup_events, included_service_events)'
            . " VALUES ('rule', {$timePeriodId}, {$hostEvents}, {$serviceEvents})"
        );
        $this->insert(
            "INSERT INTO notification_hg_relation (notification_id, hg_id) VALUES ({$notificationId}, {$hostGroupId})"
        );

        return $notificationId;
    }

    /**
     * @return array<int,NotifiableHost> the hosts of the rule, by ID
     */
    private function findHosts(int $notificationId): array
    {
        $repository = new DbReadNotifiableResourceRepository($this->db, [new HostGroupRequestProvider()]);

        $hosts = [];
        foreach ($repository->findAllForActivatedNotifications() as $resource) {
            if ($resource->getNotificationId() !== $notificationId) {
                continue;
            }
            foreach ($resource->getHosts() as $host) {
                $hosts[$host->getId()] = $host;
            }
        }

        return $hosts;
    }

    private function insert(string $query): int
    {
        $this->db->exec($query);

        return (int) $this->db->lastInsertId();
    }
}
