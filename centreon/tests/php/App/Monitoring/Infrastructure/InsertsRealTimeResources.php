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
 * Writes the broker's real-time rows (resources, tags, resources_tags), the ACL cache, and configuration host groups
 * inside the test transaction. Random ids keep rows other tests leave behind from colliding.
 */
trait InsertsRealTimeResources
{
    private const HOST_GROUP_TAG = 1;

    private Connection $realTimeConnection;

    private Connection $configurationConnection;

    /**
     * A poller as the broker records it, running, not deleted and alive now unless told otherwise.
     *
     * @param ?int $silentForSeconds null for a poller never heard from (no last_alive)
     */
    private function insertPoller(bool $running = true, ?int $silentForSeconds = 0, bool $deleted = false): int
    {
        $pollerId = random_int(100_000_000, 2_000_000_000);
        $this->realTimeConnection->insert('instances', [
            'instance_id' => $pollerId,
            'name' => "poller-{$pollerId}",
            'running' => $running ? 1 : 0,
            'last_alive' => $silentForSeconds === null ? null : $this->realTimeNow() - $silentForSeconds,
            'deleted' => $deleted ? 1 : 0,
        ]);

        return $pollerId;
    }

    /**
     * The current time of the code under test, as a timestamp: a test that fixes the clock overrides it.
     */
    private function realTimeNow(): int
    {
        return time();
    }

    /**
     * @param ?int $status 0 up, 1 down, 2 unreachable, 4 pending, null never checked
     */
    private function insertHost(
        string $name,
        int $pollerId,
        ?int $status = 0,
        bool $acknowledged = false,
        bool $inDowntime = false,
        bool $enabled = true,
    ): int {
        $hostId = random_int(100_000_000, 2_000_000_000);
        $this->realTimeConnection->insert('resources', [
            'id' => $hostId,
            'parent_id' => 0,
            'type' => 1,
            'status' => $status,
            'acknowledged' => $acknowledged ? 1 : 0,
            'in_downtime' => $inDowntime ? 1 : 0,
            'poller_id' => $pollerId,
            'name' => $name,
            'enabled' => $enabled ? 1 : 0,
        ]);

        return $hostId;
    }

    /**
     * @param ?int $status 0 ok, 1 warning, 2 critical, 3 unknown, 4 pending, null never checked
     */
    private function insertService(
        int $hostId,
        string $name,
        ?int $status = 0,
        bool $acknowledged = false,
        bool $inDowntime = false,
        bool $enabled = true,
    ): int {
        $serviceId = random_int(100_000_000, 2_000_000_000);
        $this->realTimeConnection->insert('resources', [
            'id' => $serviceId,
            'parent_id' => $hostId,
            'type' => 0,
            'status' => $status,
            'acknowledged' => $acknowledged ? 1 : 0,
            'in_downtime' => $inDowntime ? 1 : 0,
            'poller_id' => $this->realTimeConnection->fetchOne('SELECT poller_id FROM resources WHERE id = ? AND type = 1', [$hostId]),
            'name' => $name,
            'parent_name' => $this->realTimeConnection->fetchOne('SELECT name FROM resources WHERE id = ? AND type = 1', [$hostId]),
            'enabled' => $enabled ? 1 : 0,
        ]);

        return $serviceId;
    }

    /**
     * A host group of the configuration, tagging its hosts as the broker does; a host group without host has no tag,
     * as the broker writes none.
     */
    private function insertHostGroup(string $name, int ...$hostIds): int
    {
        $this->configurationConnection->insert('hostgroup', ['hg_name' => $name]);
        $hostGroupId = (int) $this->configurationConnection->lastInsertId();
        if ($hostIds !== []) {
            $this->tag(self::HOST_GROUP_TAG, $hostGroupId, $name, ...$hostIds);
        }

        return $hostGroupId;
    }

    /**
     * A tag of the real-time database on the hosts: a host group (1), a host category (3)...
     */
    private function tag(int $type, int $id, string $name, int ...$hostIds): void
    {
        $this->realTimeConnection->insert('tags', ['id' => $id, 'type' => $type, 'name' => $name]);
        $tagId = (int) $this->realTimeConnection->lastInsertId();
        foreach ($hostIds as $hostId) {
            $this->realTimeConnection->insert('resources_tags', [
                'tag_id' => $tagId,
                'resource_id' => $this->realTimeConnection->fetchOne('SELECT resource_id FROM resources WHERE id = ? AND type = 1', [$hostId]),
            ]);
        }
    }

    /**
     * Grants a host (no service) or one of its services to an Access Group in the ACL cache.
     */
    private function grantInAclCache(int $accessGroupId, int $hostId, ?int $serviceId = null): void
    {
        $this->realTimeConnection->insert('centreon_acl', ['group_id' => $accessGroupId, 'host_id' => $hostId, 'service_id' => $serviceId]);
    }
}
