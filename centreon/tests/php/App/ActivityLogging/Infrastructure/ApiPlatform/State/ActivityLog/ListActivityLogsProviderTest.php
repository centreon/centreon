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
use Tests\App\Shared\ApiTestCase;

final class ListActivityLogsProviderTest extends ApiTestCase
{
    private const ENDPOINT = '/api/administration/activity-logs';

    // CentreonACL read-only access right, see Centreon\Domain\Repository\TopologyRepository
    private const ACL_ACCESS_READ_ONLY = 2;

    // topology pages whose hierarchy builds ROLE_ADMINISTRATION_LOGS_R
    private const LOGS_TOPOLOGY_PAGES = [5, 508];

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

    public function testItRejectsAnAnonymousUser(): void
    {
        $this->request('GET', self::ENDPOINT);

        self::assertResponseStatusCodeSame(401);
    }

    public function testItIsNotServedUnderApiLatest(): void
    {
        $this->login();

        $this->request('GET', '/api/latest/administration/activity-logs');

        self::assertResponseStatusCodeSame(404);
    }

    public function testItForbidsAUserWithoutTheLogsPageBeforeCheckingFilters(): void
    {
        $username = bin2hex(random_bytes(8));
        $this->createApiUser($this->connection, $username, admin: false);
        $this->login($username);

        $this->request('GET', self::ENDPOINT, ['query' => ['action' => 'Unknown']]);

        self::assertResponseStatusCodeSame(403);
        self::assertJsonContains(['message' => 'You are not allowed to list activity logs']);
    }

    public function testItAnswersAnInvalidFilterWithThePlatformErrorBody(): void
    {
        $this->login();

        $this->request('GET', self::ENDPOINT, ['query' => ['action' => 'Unknown']]);

        self::assertResponseStatusCodeSame(400);
        self::assertJsonEquals([
            'code' => 0,
            'message' => 'The "action" filter must be one of "Add", "Update", "Delete", "Enable", "Disable".',
        ]);
    }

    public function testItListsEveryLogToANonAdminWithTheLogsPage(): void
    {
        $tag = Uuid::v4()->toRfc4122();
        $contactId = $this->loginAsLogsReader($tag);
        $hostId = $this->insertHost("host-{$tag}");
        $serviceId = random_int(1_000_000_000, 2_000_000_000);
        $deletedContactId = random_int(1_000_000_000, 2_000_000_000);

        $parentLogId = $this->insertLog($serviceId, 'service', "{$tag}-svc", 1_700_000_000, $contactId, ['service_hPars' => (string) $hostId]);
        $systemLogId = $this->insertLog(random_int(1_000_000_000, 2_000_000_000), 'hostgroup', "{$tag}-group", 1_700_000_100, null);
        $deletedActorLogId = $this->insertLog(random_int(1_000_000_000, 2_000_000_000), 'command', "{$tag}-command", 1_700_000_200, $deletedContactId);

        $response = $this->request('GET', self::ENDPOINT, ['query' => ['object_name' => ['lk' => $tag]]]);

        self::assertResponseIsSuccessful();
        /** @var array<string, mixed> $body */
        $body = $response->toArray();
        self::assertArrayNotHasKey('totalItems', $body);
        self::assertSame(
            [
                [
                    'id' => $deletedActorLogId,
                    'date' => $this->rendered(1_700_000_200),
                    'action' => 'Update',
                    'target' => ['id' => $this->targetIdOf($deletedActorLogId), 'type' => 'Command', 'name' => "{$tag}-command"],
                    'actor' => ['id' => $deletedContactId],
                ],
                [
                    'id' => $systemLogId,
                    'date' => $this->rendered(1_700_000_100),
                    'action' => 'Update',
                    'target' => ['id' => $this->targetIdOf($systemLogId), 'type' => 'HostGroup', 'name' => "{$tag}-group"],
                ],
                [
                    'id' => $parentLogId,
                    'date' => $this->rendered(1_700_000_000),
                    'action' => 'Update',
                    'target' => [
                        'id' => $serviceId,
                        'type' => 'Service',
                        'name' => "{$tag}-svc",
                        'parent' => ['type' => 'Host', 'names' => ["host-{$tag}"]],
                    ],
                    'actor' => ['id' => $contactId, 'name' => $tag],
                ],
            ],
            $this->withoutJsonLdKeys($this->members($body)),
        );
    }

    public function testItShowsAndFiltersAMassChangeAsAnUpdate(): void
    {
        $tag = Uuid::v4()->toRfc4122();
        $this->login();
        $massChangeId = $this->insertLog(random_int(1_000_000_000, 2_000_000_000), 'command', "{$tag}-command", 1_700_000_000, null, action: 'mc');

        $response = $this->request('GET', self::ENDPOINT, ['query' => ['object_name' => ['lk' => $tag], 'action' => 'Update']]);

        self::assertResponseIsSuccessful();
        /** @var array<string, mixed> $body */
        $body = $response->toArray();
        self::assertSame(
            [['id' => $massChangeId, 'action' => 'Update']],
            array_map(
                static fn (mixed $log): array => array_intersect_key((array) $log, ['id' => true, 'action' => true]),
                $this->withoutJsonLdKeys($this->members($body)),
            ),
        );
    }

    public function testItIgnoresAnEmptyDateBound(): void
    {
        $tag = Uuid::v4()->toRfc4122();
        $this->login();
        $logId = $this->insertLog(1, 'host', $tag, 1_700_000_000, null);

        $response = $this->request('GET', self::ENDPOINT, ['query' => ['object_name' => ['lk' => $tag], 'date' => ['from' => '', 'to' => '']]]);

        self::assertResponseIsSuccessful();
        self::assertSame([$logId], array_column($this->members($response->toArray()), 'id'));
    }

    public function testItLinksTheNextPageFromAFullPageOnly(): void
    {
        $tag = Uuid::v4()->toRfc4122();
        $this->login();
        foreach ([1, 2, 3] as $index) {
            $this->insertLog($index, 'host', "{$tag}-{$index}", 1_700_000_000 + $index, null);
        }

        $fullPage = $this->request('GET', self::ENDPOINT, ['query' => ['object_name' => ['lk' => $tag], 'itemsPerPage' => 2]])->toArray();
        $lastPage = $this->request('GET', self::ENDPOINT, ['query' => ['object_name' => ['lk' => $tag], 'itemsPerPage' => 2, 'page' => 2]])->toArray();
        $fullLastPage = $this->request('GET', self::ENDPOINT, ['query' => ['object_name' => ['lk' => $tag], 'itemsPerPage' => 3]])->toArray();
        $emptyPage = $this->request('GET', self::ENDPOINT, ['query' => ['object_name' => ['lk' => $tag], 'itemsPerPage' => 3, 'page' => 2]])->toArray();

        self::assertCount(2, $this->members($fullPage));
        self::assertArrayHasKey('next', $this->view($fullPage));
        self::assertCount(1, $this->members($lastPage));
        self::assertArrayNotHasKey('next', $this->view($lastPage));
        self::assertCount(3, $this->members($fullLastPage));
        self::assertArrayHasKey('next', $this->view($fullLastPage));
        self::assertCount(0, $this->members($emptyPage));
        self::assertArrayNotHasKey('next', $this->view($emptyPage));
    }

    private function loginAsLogsReader(string $alias): int
    {
        $this->createApiUser($this->connection, $alias, admin: false);
        $contactId = $this->connection->fetchOne('SELECT contact_id FROM contact WHERE contact_alias = :alias', ['alias' => $alias]);
        \assert(is_numeric($contactId));

        $this->connection->insert('acl_groups', ['acl_group_name' => "logs-{$alias}", 'acl_group_alias' => "logs-{$alias}", 'acl_group_activate' => '1']);
        $aclGroupId = (int) $this->connection->lastInsertId();
        $this->connection->insert('acl_group_contacts_relations', ['acl_group_id' => $aclGroupId, 'contact_contact_id' => (int) $contactId]);
        $this->connection->insert('acl_topology', ['acl_topo_name' => "logs-{$alias}", 'acl_topo_alias' => "logs-{$alias}", 'acl_topo_activate' => '1']);

        $aclTopologyId = (int) $this->connection->lastInsertId();
        $this->connection->insert('acl_group_topology_relations', ['acl_group_id' => $aclGroupId, 'acl_topology_id' => $aclTopologyId]);
        foreach (self::LOGS_TOPOLOGY_PAGES as $page) {
            $topologyId = $this->connection->fetchOne('SELECT topology_id FROM topology WHERE topology_page = :page', ['page' => $page]);
            \assert(is_numeric($topologyId));
            $this->connection->insert('acl_topology_relations', [
                'topology_topology_id' => (int) $topologyId,
                'acl_topo_id' => $aclTopologyId,
                'access_right' => self::ACL_ACCESS_READ_ONLY,
            ]);
        }

        $this->login($alias);

        return (int) $contactId;
    }

    private function insertHost(string $name): int
    {
        $this->connection->insert('host', ['host_name' => $name, 'host_register' => '1']);

        return (int) $this->connection->lastInsertId();
    }

    /**
     * @param array<string, string> $fields
     */
    private function insertLog(int $objectId, string $type, string $name, int $date, ?int $contactId, array $fields = [], string $action = 'c'): int
    {
        $this->realtimeConnection->insert('log_action', [
            'action_log_date' => $date,
            'object_type' => $type,
            'object_id' => $objectId,
            'object_name' => $name,
            'action_type' => $action,
            'log_contact_id' => $contactId,
        ]);
        $logId = (int) $this->realtimeConnection->lastInsertId();

        foreach ($fields as $fieldName => $value) {
            $this->realtimeConnection->insert('log_action_modification', ['field_name' => $fieldName, 'field_value' => $value, 'action_log_id' => $logId]);
        }

        return $logId;
    }

    private function targetIdOf(int $logId): int
    {
        $objectId = $this->realtimeConnection->fetchOne('SELECT object_id FROM log_action WHERE action_log_id = :id', ['id' => $logId]);
        \assert(is_numeric($objectId));

        return (int) $objectId;
    }

    private function rendered(int $timestamp): string
    {
        return (new \DateTimeImmutable('@' . $timestamp))->setTimezone(new \DateTimeZone(date_default_timezone_get()))->format(\DATE_RFC3339);
    }

    /**
     * @param array<mixed> $body
     *
     * @return list<array<string, mixed>>
     */
    private function members(array $body): array
    {
        $members = $body['member'] ?? null;
        \assert(is_array($members) && array_is_list($members));

        /** @var list<array<string, mixed>> $members */
        return $members;
    }

    /**
     * The data only: the JSON-LD "@id" and "@type" keys left out at every level.
     *
     * @param array<mixed> $data
     *
     * @return array<mixed>
     */
    private function withoutJsonLdKeys(array $data): array
    {
        $result = [];
        foreach ($data as $key => $value) {
            if ($key === '@id') {
                continue;
            }
            if ($key === '@type') {
                continue;
            }
            $result[$key] = is_array($value) ? $this->withoutJsonLdKeys($value) : $value;
        }

        return $result;
    }

    /**
     * @param array<mixed> $body
     *
     * @return array<string, mixed>
     */
    private function view(array $body): array
    {
        $view = $body['view'] ?? [];
        \assert(is_array($view));

        /** @var array<string, mixed> $view */
        return $view;
    }
}
