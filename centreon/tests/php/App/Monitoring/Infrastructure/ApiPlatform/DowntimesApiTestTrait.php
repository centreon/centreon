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

namespace Tests\App\Monitoring\Infrastructure\ApiPlatform;

use Doctrine\DBAL\Connection;

/**
 * Logs in non-admin users holding the Monitoring > Downtimes > Downtimes page, and grants them host groups,
 * service groups and pollers (needs ApiTestCase).
 */
trait DowntimesApiTestTrait
{
    use MonitoringApiTestTrait;

    // topology pages whose hierarchy builds ROLE_MONITORING_DOWNTIMES_DOWNTIMES_R[W] (www/install/insertTopology.sql)
    private const DOWNTIMES_TOPOLOGY_PAGES = [2, 210, 21001];
    private const SCHEDULE_HOST_DOWNTIMES = 'host_schedule_downtime';
    private const SCHEDULE_SERVICE_DOWNTIMES = 'service_schedule_downtime';

    /**
     * Logs in, with an API token, a new non-admin user whose only Access Group holds the Downtimes page, with the
     * given access right, and the given action rules.
     *
     * @param ?int $accessRight null for no page at all
     * @param list<string> $actions the action rules, e.g. host_schedule_downtime
     * @param bool $reachApiRealtime the contact's "Reach API Realtime" right, needed by a call with a token
     *
     * @return array{alias: string, contactId: int, accessGroupId: int} the Access Group the ACL cache rows are granted to
     */
    private function loginAsDowntimeUser(Connection $connection, ?int $accessRight, array $actions = [], bool $reachApiRealtime = true): array
    {
        return $this->loginAsMonitoringUser($connection, self::DOWNTIMES_TOPOLOGY_PAGES, $accessRight, $actions, $reachApiRealtime);
    }

    /**
     * Grants the Access Group an ACL resource holding the host groups, service groups and pollers, created in the
     * configuration database under the ids the real-time database knows them by. A resource listing no poller
     * grants every poller.
     *
     * @param list<int> $hostGroupIds
     * @param list<int> $serviceGroupIds
     * @param list<int> $pollerIds
     */
    private function grantAclResource(Connection $connection, int $accessGroupId, array $hostGroupIds = [], array $serviceGroupIds = [], array $pollerIds = []): void
    {
        $name = 'res' . bin2hex(random_bytes(6));
        $connection->insert('acl_resources', [
            'acl_res_name' => $name,
            'acl_res_alias' => $name,
            'acl_res_activate' => '1',
            'all_hosts' => '0',
            'all_hostgroups' => '0',
            'all_servicegroups' => '0',
        ]);
        $resourceId = (int) $connection->lastInsertId();
        $connection->insert('acl_res_group_relations', ['acl_res_id' => $resourceId, 'acl_group_id' => $accessGroupId]);

        foreach ($hostGroupIds as $hostGroupId) {
            if ($connection->fetchOne('SELECT 1 FROM hostgroup WHERE hg_id = ?', [$hostGroupId]) === false) {
                $connection->insert('hostgroup', ['hg_id' => $hostGroupId, 'hg_name' => "hg-{$hostGroupId}"]);
            }
            $connection->insert('acl_resources_hg_relations', ['hg_hg_id' => $hostGroupId, 'acl_res_id' => $resourceId]);
        }

        foreach ($serviceGroupIds as $serviceGroupId) {
            if ($connection->fetchOne('SELECT 1 FROM servicegroup WHERE sg_id = ?', [$serviceGroupId]) === false) {
                $connection->insert('servicegroup', ['sg_id' => $serviceGroupId, 'sg_name' => "sg-{$serviceGroupId}"]);
            }
            $connection->insert('acl_resources_sg_relations', ['sg_id' => $serviceGroupId, 'acl_res_id' => $resourceId]);
        }

        foreach ($pollerIds as $pollerId) {
            if ($connection->fetchOne('SELECT 1 FROM nagios_server WHERE id = ?', [$pollerId]) === false) {
                $connection->insert('nagios_server', [
                    'id' => $pollerId,
                    'name' => "poller-{$pollerId}",
                    'ns_ip_address' => '127.0.0.1',
                    'uid' => random_int(1, \PHP_INT_MAX),
                ]);
            }
            $connection->insert('acl_resources_poller_relations', ['poller_id' => $pollerId, 'acl_res_id' => $resourceId]);
        }
    }
}
