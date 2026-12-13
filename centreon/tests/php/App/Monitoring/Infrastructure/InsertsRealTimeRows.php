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

namespace Tests\App\Monitoring\Infrastructure;

use Doctrine\DBAL\Connection;

/**
 * Writes the rows the broker and the ACL cache keep in the real-time database, through the real-time connection,
 * inside the test's transaction. The ids of pollers, hosts and services are drawn at random, so rows other tests
 * may leave behind never collide, nor those of host and service groups; comments and downtimes take the next id of
 * their table.
 */
trait InsertsRealTimeRows
{
    private Connection $realTimeConnection;

    private function insertPoller(): int
    {
        $pollerId = random_int(100_000_000, 2_000_000_000);
        $this->realTimeConnection->insert('instances', ['instance_id' => $pollerId, 'name' => "poller-{$pollerId}"]);

        return $pollerId;
    }

    private function insertHost(string $name, int $pollerId, bool $enabled = true): int
    {
        $hostId = random_int(100_000_000, 2_000_000_000);
        $this->realTimeConnection->insert('hosts', [
            'host_id' => $hostId,
            'name' => $name,
            'instance_id' => $pollerId,
            'enabled' => $enabled ? 1 : 0,
        ]);

        return $hostId;
    }

    private function insertService(int $hostId, string $description, ?string $displayName = null, bool $enabled = true): int
    {
        $serviceId = random_int(100_000_000, 2_000_000_000);
        $this->realTimeConnection->insert('services', [
            'host_id' => $hostId,
            'service_id' => $serviceId,
            'description' => $description,
            'display_name' => $displayName,
            'enabled' => $enabled ? 1 : 0,
        ]);

        return $serviceId;
    }

    /**
     * A comment as the broker stores it: a host comment has a service id of 0, an active one no deletion time. It
     * is held by the poller of its host unless told otherwise.
     *
     * @param array<string, int|string|null> $columns overrides the defaults
     */
    private function insertComment(int $hostId, int $serviceId = 0, array $columns = []): int
    {
        $this->realTimeConnection->insert('comments', [
            'host_id' => $hostId,
            'instance_id' => $this->realTimeConnection->fetchOne('SELECT instance_id FROM hosts WHERE host_id = ?', [$hostId]),
            'service_id' => $serviceId,
            'internal_id' => random_int(1, 2_000_000_000),
            'entry_time' => 1_700_000_000,
            'author' => 'admin',
            'data' => 'Disk replaced',
            'persistent' => 1,
            'entry_type' => 1,
            'deletion_time' => null,
            ...$columns,
        ]);

        return (int) $this->realTimeConnection->lastInsertId();
    }

    /**
     * Grants a host (no service) or one of its services to an Access Group in the ACL cache.
     */
    private function grantInAclCache(int $accessGroupId, int $hostId, ?int $serviceId = null): void
    {
        $this->realTimeConnection->insert('centreon_acl', ['group_id' => $accessGroupId, 'host_id' => $hostId, 'service_id' => $serviceId]);
    }

    /**
     * A downtime as the broker stores it: a host downtime has a service id of 0 and a type of 2, a service one a type
     * of 1. By default it is fixed, scheduled an hour ahead for an hour, and held by the poller of its host.
     *
     * @param array<string, int|string|null> $columns overrides the defaults
     */
    private function insertDowntime(int $hostId, int $serviceId = 0, array $columns = []): int
    {
        $now = time();
        $this->realTimeConnection->insert('downtimes', [
            'host_id' => $hostId,
            'service_id' => $serviceId,
            'type' => $serviceId === 0 ? 2 : 1,
            'instance_id' => $this->realTimeConnection->fetchOne('SELECT instance_id FROM hosts WHERE host_id = ?', [$hostId]),
            'internal_id' => random_int(1, 2_000_000_000),
            'entry_time' => 1_700_000_000,
            'start_time' => $now + 3600,
            'end_time' => $now + 7200,
            'duration' => 3600,
            'fixed' => 1,
            'author' => 'admin',
            'comment_data' => 'Disk replacement',
            'started' => 0,
            'cancelled' => 0,
            'actual_start_time' => null,
            'actual_end_time' => null,
            'deletion_time' => null,
            ...$columns,
        ]);

        return (int) $this->realTimeConnection->lastInsertId();
    }

    /**
     * A host group of the real-time database holding the hosts.
     */
    private function insertHostGroup(string $name, int ...$hostIds): int
    {
        $hostGroupId = random_int(100_000_000, 2_000_000_000);
        $this->realTimeConnection->insert('hostgroups', ['hostgroup_id' => $hostGroupId, 'name' => $name]);
        foreach ($hostIds as $hostId) {
            $this->realTimeConnection->insert('hosts_hostgroups', ['host_id' => $hostId, 'hostgroup_id' => $hostGroupId]);
        }

        return $hostGroupId;
    }

    /**
     * A service group of the real-time database holding the services.
     *
     * @param array{int, int} ...$services pairs of host id and service id
     */
    private function insertServiceGroup(string $name, array ...$services): int
    {
        $serviceGroupId = random_int(100_000_000, 2_000_000_000);
        $this->realTimeConnection->insert('servicegroups', ['servicegroup_id' => $serviceGroupId, 'name' => $name]);
        foreach ($services as [$hostId, $serviceId]) {
            $this->realTimeConnection->insert('services_servicegroups', ['host_id' => $hostId, 'service_id' => $serviceId, 'servicegroup_id' => $serviceGroupId]);
        }

        return $serviceGroupId;
    }
}
