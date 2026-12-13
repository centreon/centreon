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
 * Logs in non-admin users holding the Monitoring > Downtimes > Comments page (needs ApiTestCase).
 */
trait CommentsApiTestTrait
{
    use MonitoringApiTestTrait;

    // topology pages whose hierarchy builds ROLE_MONITORING_DOWNTIMES_COMMENTS_R[W] (www/install/insertTopology.sql)
    private const COMMENTS_TOPOLOGY_PAGES = [2, 210, 21002];
    private const COMMENT_HOSTS = 'host_comment';
    private const COMMENT_SERVICES = 'service_comment';

    /**
     * Logs in, with an API token, a new non-admin user whose only Access Group holds the Comments page, with the
     * given access right, and the given action rules.
     *
     * @param ?int $accessRight null for no page at all
     * @param list<string> $actions the action rules, e.g. host_comment
     * @param bool $reachApiRealtime the contact's "Reach API Realtime" right, needed by a call with a token
     *
     * @return array{alias: string, contactId: int, accessGroupId: int} the Access Group the ACL cache rows are granted to
     */
    private function loginAsCommentUser(Connection $connection, ?int $accessRight, array $actions = [], bool $reachApiRealtime = true): array
    {
        return $this->loginAsMonitoringUser($connection, self::COMMENTS_TOPOLOGY_PAGES, $accessRight, $actions, $reachApiRealtime);
    }
}
