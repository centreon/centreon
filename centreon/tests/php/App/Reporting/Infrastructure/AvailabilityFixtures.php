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

namespace Tests\App\Reporting\Infrastructure;

use Doctrine\DBAL\Connection;
use Webmozart\Assert\Assert;

/**
 * Builds what an availability report reads, through the configuration connection so that every row sits in the
 * test's transaction: the configuration, the real-time membership and ACL cache, and the archive of the reporting
 * cron, both across databases.
 *
 * Requires the using class to set `$connection` to the configuration connection.
 */
trait AvailabilityFixtures
{
    private const DAY = 86_400;

    private Connection $connection;

    private ?int $instanceId = null;

    private function realTime(string $table): string
    {
        $realTimeConnection = self::getContainer()->get('doctrine.dbal.realtime_connection');
        Assert::isInstanceOf($realTimeConnection, Connection::class);
        $database = $realTimeConnection->getDatabase();
        Assert::stringNotEmpty($database);

        return $this->connection->quoteSingleIdentifier($database) . '.' . $table;
    }

    private function insertHost(string $name, bool $enabled = true, bool $template = false): int
    {
        $this->connection->insert('host', [
            'host_name' => $name,
            'host_address' => '127.0.0.1',
            'host_activate' => $enabled ? '1' : '0',
            'host_register' => $template ? '0' : '1',
        ]);
        $hostId = (int) $this->connection->lastInsertId();

        // the real-time host the service group membership refers to
        if ($this->instanceId === null) {
            $this->instanceId = 990_000 + random_int(0, 9_999);
            $this->connection->insert($this->realTime('instances'), ['instance_id' => $this->instanceId, 'name' => 'reporting-poller']);
        }
        $this->connection->insert($this->realTime('hosts'), ['host_id' => $hostId, 'name' => $name, 'instance_id' => $this->instanceId]);

        return $hostId;
    }

    /**
     * A service linked to the host.
     */
    private function insertService(string $description, int $hostId, bool $enabled = true): int
    {
        $serviceId = $this->insertBareService($description, $enabled);
        $this->connection->insert('host_service_relation', ['host_host_id' => $hostId, 'service_service_id' => $serviceId]);

        return $serviceId;
    }

    /**
     * A service linked to a host group, thus to each of its hosts.
     */
    private function insertHostGroupService(string $description, int $hostGroupId): int
    {
        $serviceId = $this->insertBareService($description, true);
        $this->connection->insert('host_service_relation', ['hostgroup_hg_id' => $hostGroupId, 'service_service_id' => $serviceId]);

        return $serviceId;
    }

    private function insertBareService(string $description, bool $enabled): int
    {
        $this->connection->insert('service', [
            'service_description' => $description,
            'service_activate' => $enabled ? '1' : '0',
            'service_register' => '1',
        ]);

        return (int) $this->connection->lastInsertId();
    }

    /**
     * @param list<int> $hostIds
     */
    private function insertHostGroup(string $name, array $hostIds, bool $enabled = true): int
    {
        $this->connection->insert('hostgroup', ['hg_name' => $name, 'hg_alias' => $name, 'hg_activate' => $enabled ? '1' : '0']);
        $hostGroupId = (int) $this->connection->lastInsertId();
        foreach ($hostIds as $hostId) {
            $this->connection->insert('hostgroup_relation', ['hostgroup_hg_id' => $hostGroupId, 'host_host_id' => $hostId]);
        }

        return $hostGroupId;
    }

    /**
     * A service group, with its members as the real-time database resolves them.
     *
     * @param list<array{int, int}> $members (host id, service id) pairs
     */
    private function insertServiceGroup(string $name, array $members, bool $enabled = true): int
    {
        $this->connection->insert('servicegroup', ['sg_name' => $name, 'sg_alias' => $name, 'sg_activate' => $enabled ? '1' : '0']);
        $serviceGroupId = (int) $this->connection->lastInsertId();
        $this->connection->insert($this->realTime('servicegroups'), ['servicegroup_id' => $serviceGroupId, 'name' => $name]);
        foreach ($members as [$hostId, $serviceId]) {
            $this->connection->insert('servicegroup_relation', [
                'servicegroup_sg_id' => $serviceGroupId,
                'host_host_id' => $hostId,
                'service_service_id' => $serviceId,
            ]);
            $this->connection->insert($this->realTime('services_servicegroups'), [
                'host_id' => $hostId,
                'service_id' => $serviceId,
                'servicegroup_id' => $serviceGroupId,
            ]);
        }

        return $serviceGroupId;
    }

    /**
     * A day of the archive of a host, from its start.
     *
     * @param array{up?: int, down?: int, unreachable?: int, undetermined?: int, downtime?: int} $durations
     * @param array{up?: int, down?: int, unreachable?: int} $alerts
     */
    private function archiveHostDay(int $hostId, int $dayStart, array $durations, array $alerts = [], int $dayLength = self::DAY): void
    {
        $this->connection->insert($this->realTime('log_archive_host'), [
            'host_id' => $hostId,
            'UPTimeScheduled' => $durations['up'] ?? 0,
            'UPnbEvent' => $alerts['up'] ?? 0,
            'DOWNTimeScheduled' => $durations['down'] ?? 0,
            'DOWNnbEvent' => $alerts['down'] ?? 0,
            'UNREACHABLETimeScheduled' => $durations['unreachable'] ?? 0,
            'UNREACHABLEnbEvent' => $alerts['unreachable'] ?? 0,
            'UNDETERMINEDTimeScheduled' => $durations['undetermined'] ?? 0,
            'MaintenanceTime' => $durations['downtime'] ?? 0,
            'date_start' => $dayStart,
            'date_end' => $dayStart + $dayLength,
        ]);
    }

    /**
     * A day of the archive of a service of a host, from its start.
     *
     * @param array{ok?: int, warning?: int, critical?: int, unknown?: int, undetermined?: int, downtime?: int} $durations
     * @param array{ok?: int, warning?: int, critical?: int, unknown?: int} $alerts
     */
    private function archiveServiceDay(int $hostId, int $serviceId, int $dayStart, array $durations, array $alerts = [], int $dayLength = self::DAY): void
    {
        $this->connection->insert($this->realTime('log_archive_service'), [
            'host_id' => $hostId,
            'service_id' => $serviceId,
            'OKTimeScheduled' => $durations['ok'] ?? 0,
            'OKnbEvent' => $alerts['ok'] ?? 0,
            'WARNINGTimeScheduled' => $durations['warning'] ?? 0,
            'WARNINGnbEvent' => $alerts['warning'] ?? 0,
            'CRITICALTimeScheduled' => $durations['critical'] ?? 0,
            'CRITICALnbEvent' => $alerts['critical'] ?? 0,
            'UNKNOWNTimeScheduled' => $durations['unknown'] ?? 0,
            'UNKNOWNnbEvent' => $alerts['unknown'] ?? 0,
            'UNDETERMINEDTimeScheduled' => $durations['undetermined'] ?? 0,
            'MaintenanceTime' => $durations['downtime'] ?? 0,
            'date_start' => $dayStart,
            'date_end' => $dayStart + $dayLength,
        ]);
    }

    /**
     * The `report_*` parameters of the platform.
     *
     * @param list<string> $days the reporting days, as `Monday` to `Sunday`
     */
    private function setReportingSettings(array $days, int $hourStart = 0, int $minuteStart = 0, int $hourEnd = 24, int $minuteEnd = 0): void
    {
        $values = [
            'report_hour_start' => (string) $hourStart,
            'report_minute_start' => (string) $minuteStart,
            'report_hour_end' => (string) $hourEnd,
            'report_minute_end' => (string) $minuteEnd,
        ];
        foreach (['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'] as $day) {
            $values['report_' . $day] = \in_array($day, $days, true) ? '1' : '0';
        }
        foreach ($values as $key => $value) {
            $this->connection->executeStatement('DELETE FROM contact_param WHERE cp_key = ? AND cp_contact_id IS NULL', [$key]);
            $this->connection->insert('contact_param', ['cp_key' => $key, 'cp_value' => $value, 'cp_contact_id' => null]);
        }
    }

    private function insertContact(string $alias, bool $admin = false): int
    {
        $this->connection->insert('contact', [
            'contact_name' => $alias,
            'contact_alias' => $alias,
            'contact_admin' => $admin ? '1' : '0',
            'contact_register' => '1',
            'contact_activate' => '1',
            'contact_email' => $alias . '@example.com',
        ]);

        return (int) $this->connection->lastInsertId();
    }

    /**
     * An enabled Access Group of the contact.
     */
    private function insertAccessGroup(int $contactId, string $name): int
    {
        $this->connection->insert('acl_groups', ['acl_group_name' => $name, 'acl_group_alias' => $name, 'acl_group_activate' => '1']);
        $accessGroupId = (int) $this->connection->lastInsertId();
        $this->connection->insert('acl_group_contacts_relations', ['acl_group_id' => $accessGroupId, 'contact_contact_id' => $contactId]);

        return $accessGroupId;
    }

    /**
     * The menu access of the Access Group to pages, with their parents.
     *
     * @param list<int> $pages
     */
    private function grantPages(int $accessGroupId, array $pages, int $accessRight = AvailabilityPages::READ_ONLY): void
    {
        $name = "menu-{$accessGroupId}-" . implode('-', $pages);
        $this->connection->insert('acl_topology', ['acl_topo_name' => $name, 'acl_topo_alias' => $name, 'acl_topo_activate' => '1']);
        $aclTopologyId = (int) $this->connection->lastInsertId();
        $this->connection->insert('acl_group_topology_relations', ['acl_group_id' => $accessGroupId, 'acl_topology_id' => $aclTopologyId]);
        foreach (array_unique($pages) as $page) {
            $topologyId = $this->connection->fetchOne('SELECT topology_id FROM topology WHERE topology_page = ?', [$page]);
            Assert::numeric($topologyId, "the topology page {$page} is missing");
            $this->connection->insert('acl_topology_relations', [
                'topology_topology_id' => (int) $topologyId,
                'acl_topo_id' => $aclTopologyId,
                'access_right' => $accessRight,
            ]);
        }
    }

    /**
     * The host, in the real-time ACL cache of the Access Group.
     */
    private function grantHost(int $accessGroupId, int $hostId): void
    {
        $this->connection->insert($this->realTime('centreon_acl'), ['group_id' => $accessGroupId, 'host_id' => $hostId, 'service_id' => null]);
    }

    /**
     * The (host, service) pair, in the real-time ACL cache of the Access Group.
     */
    private function grantService(int $accessGroupId, int $hostId, int $serviceId): void
    {
        $this->connection->insert($this->realTime('centreon_acl'), ['group_id' => $accessGroupId, 'host_id' => $hostId, 'service_id' => $serviceId]);
    }

    /**
     * An ACL resource of the Access Group granting host groups and service groups.
     *
     * @param list<int> $hostGroupIds
     * @param list<int> $serviceGroupIds
     */
    private function grantGroups(int $accessGroupId, array $hostGroupIds = [], array $serviceGroupIds = []): void
    {
        $name = "resource-{$accessGroupId}-" . random_int(0, 999_999);
        $this->connection->insert('acl_resources', [
            'acl_res_name' => $name,
            'acl_res_alias' => $name,
            'all_hosts' => '0',
            'all_hostgroups' => '0',
            'all_servicegroups' => '0',
            'acl_res_activate' => '1',
        ]);
        $resourceId = (int) $this->connection->lastInsertId();
        $this->connection->insert('acl_res_group_relations', ['acl_res_id' => $resourceId, 'acl_group_id' => $accessGroupId]);
        foreach ($hostGroupIds as $hostGroupId) {
            $this->connection->insert('acl_resources_hg_relations', ['acl_res_id' => $resourceId, 'hg_hg_id' => $hostGroupId]);
        }
        foreach ($serviceGroupIds as $serviceGroupId) {
            $this->connection->insert('acl_resources_sg_relations', ['acl_res_id' => $resourceId, 'sg_id' => $serviceGroupId]);
        }
    }

    /**
     * The start of a day, at midnight UTC, the time zone of the tests.
     */
    private static function day(string $date): int
    {
        return (new \DateTimeImmutable($date . ' 00:00:00', new \DateTimeZone('UTC')))->getTimestamp();
    }
}
