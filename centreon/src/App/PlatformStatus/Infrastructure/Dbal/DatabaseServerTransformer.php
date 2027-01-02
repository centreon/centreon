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

namespace App\PlatformStatus\Infrastructure\Dbal;

use App\PlatformStatus\Domain\Model\Databases\DatabaseRoleEnum;
use App\PlatformStatus\Domain\Model\Databases\DatabaseServer;
use App\Shared\Infrastructure\TransformerInterface;

/**
 * @phpstan-type ServerFiguresTypeAlias array{
 *     roles: non-empty-list<DatabaseRoleEnum>,
 *     statuses: array<string, string>,
 *     variables: array<string, string>,
 *     readAt: \DateTimeImmutable,
 * }
 *
 * @implements TransformerInterface<ServerFiguresTypeAlias, DatabaseServer>
 */
final readonly class DatabaseServerTransformer implements TransformerInterface
{
    /**
     * @param ServerFiguresTypeAlias $from
     */
    public function transform(mixed $from): DatabaseServer
    {
        ['statuses' => $statuses, 'variables' => $variables] = $from;
        $version = $variables['version'] ?? '';
        $reads = (int) ($statuses['Innodb_buffer_pool_read_requests'] ?? 0);
        $diskReads = (int) ($statuses['Innodb_buffer_pool_reads'] ?? 0);

        return new DatabaseServer(
            roles: $from['roles'],
            engine: match (true) {
                mb_stripos($version . ($variables['version_comment'] ?? ''), 'mariadb') !== false => 'MariaDB',
                mb_stripos($variables['version_comment'] ?? '', 'percona') !== false => 'Percona Server',
                default => 'MySQL',
            },
            version: explode('-', $version)[0],
            startedAt: $from['readAt']->modify(\sprintf('-%d seconds', (int) ($statuses['Uptime'] ?? 0))),
            connectionCount: (int) ($statuses['Threads_connected'] ?? 0),
            highestConnectionCount: (int) ($statuses['Max_used_connections'] ?? 0),
            maxConnectionCount: (int) ($variables['max_connections'] ?? 0),
            memorySize: (int) ($variables['innodb_buffer_pool_size'] ?? 0),
            memoryHitRate: $reads === 0 ? null : max(0.0, 1 - $diskReads / $reads),
        );
    }
}
