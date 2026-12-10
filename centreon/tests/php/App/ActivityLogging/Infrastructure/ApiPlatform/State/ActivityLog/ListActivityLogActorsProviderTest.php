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

namespace Tests\App\ActivityLogging\Infrastructure\ApiPlatform\State\ActivityLog;

use Doctrine\DBAL\Connection;
use Symfony\Component\Uid\Uuid;
use Tests\App\ActivityLogging\Infrastructure\ApiPlatform\GrantsLogsTopologyRole;
use Tests\App\Shared\ApiTestCase;

final class ListActivityLogActorsProviderTest extends ApiTestCase
{
    use GrantsLogsTopologyRole;
    private const ENDPOINT = '/api/administration/activity-logs/actors';

    private Connection $connection;

    private Connection $realtimeConnection;

    protected function setUp(): void
    {
        parent::setUp();

        /** @var Connection $connection */
        $connection = self::getContainer()->get('doctrine.dbal.default_connection');
        $this->connection = $connection;

        /** @var Connection $realtimeConnection */
        $realtimeConnection = self::getContainer()->get('doctrine.dbal.realtime_connection');
        $this->realtimeConnection = $realtimeConnection;
    }

    public function testItForbidsAUserWithoutTheLogsPage(): void
    {
        $username = bin2hex(random_bytes(8));
        $this->createApiUser($this->connection, $username, admin: false);
        $this->login($username);

        $this->request('GET', self::ENDPOINT);

        self::assertResponseStatusCodeSame(403);
        self::assertJsonContains(['message' => 'You are not allowed to list activity logs']);
    }

    public function testItListsEveryActorInOneResponse(): void
    {
        $tag = Uuid::v4()->toRfc4122();
        $readerId = $this->loginAsLogsReader($this->connection, "{$tag}-reader");
        $this->createApiUser($this->connection, "{$tag}-other");
        $otherId = $this->contactIdOf($this->connection, "{$tag}-other");
        $this->insertLog($readerId);
        $this->insertLog($otherId);

        $response = $this->request('GET', self::ENDPOINT, ['query' => ['page' => 1, 'itemsPerPage' => 1]]);

        self::assertResponseIsSuccessful();
        /** @var array<string, mixed> $body */
        $body = $response->toArray();
        self::assertArrayHasKey('totalItems', $body);
        $view = $body['view'] ?? [];
        \assert(is_array($view));
        self::assertSame([], array_intersect_key($view, ['first' => true, 'last' => true, 'next' => true]));
        $members = $body['member'] ?? null;
        \assert(is_array($members));
        $ownActors = array_values(array_filter(
            array_map(static fn (mixed $member): array => array_intersect_key((array) $member, ['id' => true, 'name' => true]), $members),
            static fn (array $actor): bool => in_array($actor['id'] ?? null, [$readerId, $otherId], true),
        ));
        self::assertSame(
            [
                ['id' => $otherId, 'name' => "{$tag}-other"],
                ['id' => $readerId, 'name' => "{$tag}-reader"],
            ],
            $ownActors,
        );
    }

    private function insertLog(int $contactId): void
    {
        $this->realtimeConnection->insert('log_action', [
            'action_log_date' => 1_700_000_000,
            'object_type' => 'host',
            'object_id' => 1,
            'object_name' => 'host',
            'action_type' => 'c',
            'log_contact_id' => $contactId,
        ]);
    }
}
