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

namespace Tests\App\MonitoringConfiguration\Infrastructure\ApiPlatform\State\Service;

use Doctrine\DBAL\Connection;
use Symfony\Component\Uid\Uuid;
use Tests\App\MonitoringConfiguration\Infrastructure\ApiPlatform\GrantsServiceGroupTopologyRole;
use Tests\App\Shared\ApiTestCase;
use Webmozart\Assert\Assert;

final class ListServicesChoicesProviderTest extends ApiTestCase
{
    use GrantsServiceGroupTopologyRole;
    private const URI = '/api/configuration/service_groups/services';

    private Connection $connection;

    private string $tag;

    protected function setUp(): void
    {
        parent::setUp();

        /** @var Connection $connection */
        $connection = self::getContainer()->get('doctrine.dbal.default_connection');
        $this->connection = $connection;

        $this->tag = Uuid::v4()->toRfc4122();
    }

    public function testItRequiresAuthentication(): void
    {
        $this->request('GET', self::URI);

        self::assertResponseStatusCodeSame(401);
    }

    public function testItIsForbiddenWithTheServiceGroupsPageReadOnly(): void
    {
        $this->loginAsServiceGroupUser($this->connection, self::ACL_ACCESS_READ_ONLY, $this->tag);

        $response = $this->request('GET', self::URI);

        self::assertResponseStatusCodeSame(403);
        self::assertSame('You are not allowed to access services', $response->toArray(false)['message']);
    }

    public function testItListsAPageOfTheServicesMatchingTheSearch(): void
    {
        $webId = $this->insertHost("web-{$this->tag}");
        $dbId = $this->insertHost("db-{$this->tag}");
        $pingId = $this->insertService('Ping');
        $this->link($webId, $pingId);
        $this->link($webId, $this->insertService('HTTP'));
        $this->link($dbId, $this->insertService('Disk'));
        $this->login();

        $body = $this->request('GET', self::URI, ['query' => ['search' => $this->tag, 'page' => '2', 'itemsPerPage' => '2']])->toArray();

        self::assertResponseStatusCodeSame(200);
        self::assertSame(3, $body['totalItems']);
        $member = $body['member'];
        Assert::isList($member);
        Assert::allIsArray($member);
        self::assertSame(
            [['id' => $pingId, 'name' => "web-{$this->tag} / Ping", 'host' => ['id' => $webId, 'name' => "web-{$this->tag}"]]],
            $this->withoutJsonLdKeys($member),
        );
        self::assertSame("/api/configuration/services/{$pingId}", $member[0]['@id']);
    }

    public function testARestrictedUserGetsOnlyTheServicesTheirAccessGroupsGrant(): void
    {
        $webId = $this->insertHost("web-{$this->tag}");
        $pingId = $this->insertService('Ping');
        $this->link($webId, $pingId);
        $this->link($webId, $this->insertService('HTTP'));
        $user = $this->loginAsServiceGroupUser($this->connection, self::ACL_ACCESS_READ_WRITE, $this->tag);
        $this->grantPair($user['accessGroupId'], $webId, $pingId);

        self::assertSame(["web-{$this->tag} / Ping"], $this->names(['search' => $this->tag]));
    }

    public function testABadParameterIsABadRequest(): void
    {
        $this->login();

        $this->request('GET', self::URI, ['query' => ['search' => ['lk' => 'web']]]);

        self::assertResponseStatusCodeSame(400);
    }

    /**
     * @param array<string, mixed> $query
     *
     * @return list<string>
     */
    private function names(array $query): array
    {
        $body = $this->request('GET', self::URI, ['query' => $query])->toArray();
        self::assertResponseStatusCodeSame(200);

        /** @var list<array{name: string}> $member */
        $member = $body['member'];

        return array_column($member, 'name');
    }

    /**
     * Drops the JSON-LD keys API Platform adds to every object (a type, an IRI or a random blank node id): they are
     * not part of the data contract.
     */
    private function withoutJsonLdKeys(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }

        $data = [];
        foreach ($value as $key => $item) {
            if (! is_string($key) || ! str_starts_with($key, '@')) {
                $data[$key] = $this->withoutJsonLdKeys($item);
            }
        }

        return $data;
    }

    private function insertHost(string $name): int
    {
        $this->connection->insert('host', ['host_name' => $name, 'host_register' => '1', 'host_activate' => '1']);

        return (int) $this->connection->lastInsertId();
    }

    private function insertService(string $name): int
    {
        $this->connection->insert('service', ['service_description' => $name, 'service_register' => '1']);

        return (int) $this->connection->lastInsertId();
    }

    private function link(int $hostId, int $serviceId): void
    {
        $this->connection->insert('host_service_relation', ['host_host_id' => $hostId, 'service_service_id' => $serviceId]);
    }

    private function grantPair(int $accessGroupId, int $hostId, int $serviceId): void
    {
        /** @var Connection $realTimeConnection */
        $realTimeConnection = self::getContainer()->get('doctrine.dbal.realtime_connection');
        $realTimeDatabaseName = $realTimeConnection->getDatabase();
        Assert::stringNotEmpty($realTimeDatabaseName);

        // Written through the configuration connection, so the row is rolled back with the test.
        $this->connection->executeStatement(
            sprintf(
                'INSERT INTO %s.centreon_acl (group_id, host_id, service_id) VALUES (:groupId, :hostId, :serviceId)',
                $this->connection->quoteSingleIdentifier($realTimeDatabaseName),
            ),
            ['groupId' => $accessGroupId, 'hostId' => $hostId, 'serviceId' => $serviceId],
        );
    }
}
