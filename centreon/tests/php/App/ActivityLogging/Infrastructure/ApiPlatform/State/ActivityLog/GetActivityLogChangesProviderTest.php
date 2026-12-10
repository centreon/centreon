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

final class GetActivityLogChangesProviderTest extends ApiTestCase
{
    use GrantsLogsTopologyRole;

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

    public function testItReturnsTheChangesOfALog(): void
    {
        $tag = Uuid::v4()->toRfc4122();
        $this->loginAsLogsReader($this->connection, "{$tag}-reader");
        $this->connection->insert('command', ['command_name' => $tag]);
        $commandId = (int) $this->connection->lastInsertId();
        $legacyEscaped = '$USER1$/check -a \\\'x\\\'';
        $this->insertLog($commandId, 'a', 1_700_000_000, ['command_name' => $tag, 'command_line' => 'v1', 'command_comment' => 'note']);
        $updateId = $this->insertLog($commandId, 'c', 1_700_000_100, ['command_name' => $tag, 'command_line' => $legacyEscaped, 'command_comment' => '']);

        $response = $this->request('GET', "/api/administration/activity-logs/{$updateId}/changes");

        self::assertResponseIsSuccessful();
        $body = $response->toArray();
        self::assertSame($updateId, $body['id'] ?? null);
        self::assertSame(
            (new \DateTimeImmutable('@1700000100'))->setTimezone(new \DateTimeZone(date_default_timezone_get()))->format(\DATE_RFC3339),
            $body['date'] ?? null,
        );
        self::assertSame('Update', $body['action'] ?? null);
        self::assertSame(
            ['id' => $commandId, 'type' => 'Command', 'configuration_url' => "/configuration/commands?mode=edit&id={$commandId}"],
            array_intersect_key((array) ($body['target'] ?? []), ['id' => true, 'type' => true, 'configuration_url' => true]),
        );
        self::assertSame(
            [
                ['field' => 'command_line', 'before' => 'v1', 'after' => $legacyEscaped],
                ['field' => 'command_comment', 'before' => 'note'],
            ],
            array_map(
                static fn (mixed $change): array => array_intersect_key((array) $change, ['field' => true, 'before' => true, 'after' => true]),
                (array) ($body['changes'] ?? []),
            ),
        );
    }

    public function testItAnswers404ForAnUnknownOrInvalidId(): void
    {
        $this->login();

        $this->request('GET', '/api/administration/activity-logs/2000000000/changes');
        self::assertResponseStatusCodeSame(404);
        self::assertJsonContains(['message' => 'Activity log not found']);

        foreach (['0', 'abc', '-1'] as $invalidId) {
            $this->request('GET', "/api/administration/activity-logs/{$invalidId}/changes");
            self::assertResponseStatusCodeSame(404);
        }
    }

    public function testItForbidsAUserWithoutTheLogsPage(): void
    {
        $username = bin2hex(random_bytes(8));
        $this->createApiUser($this->connection, $username, admin: false);
        $this->login($username);

        $this->request('GET', '/api/administration/activity-logs/1/changes');

        self::assertResponseStatusCodeSame(403);
        self::assertJsonContains(['message' => 'You are not allowed to view activity logs']);
    }

    /**
     * @param array<string, string> $details
     */
    private function insertLog(int $objectId, string $action, int $date, array $details): int
    {
        $this->realtimeConnection->insert('log_action', [
            'action_log_date' => $date,
            'object_type' => 'command',
            'object_id' => $objectId,
            'object_name' => 'command',
            'action_type' => $action,
            'log_contact_id' => 1,
        ]);
        $logId = (int) $this->realtimeConnection->lastInsertId();
        foreach ($details as $field => $value) {
            $this->realtimeConnection->insert('log_action_modification', ['action_log_id' => $logId, 'field_name' => $field, 'field_value' => $value]);
        }

        return $logId;
    }
}
