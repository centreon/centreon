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
use PHPUnit\Framework\Attributes\DataProvider;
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

    /**
     * @return iterable<string, array{?int}>
     */
    public static function provideRightsWithoutWrite(): iterable
    {
        yield 'no service groups page' => [null];

        yield 'service groups page read-only' => [self::ACL_ACCESS_READ_ONLY];
    }

    #[DataProvider('provideRightsWithoutWrite')]
    public function testItIsForbiddenWithoutTheServiceGroupsWriteRight(?int $accessRight): void
    {
        $this->loginAsServiceGroupUser($this->connection, $accessRight, $this->tag);

        $response = $this->request('GET', self::URI);

        self::assertResponseStatusCodeSame(403);
        self::assertSame('You are not allowed to access services', $response->toArray(false)['message']);
    }

    public function testItListsEachServiceOnceOnItsLowestHostByHostThenServiceName(): void
    {
        $webId = $this->insertHost("web-{$this->tag}");
        $dbId = $this->insertHost("db-{$this->tag}");
        $httpId = $this->insertService('HTTP');
        $pingId = $this->insertService('Ping');
        $diskId = $this->insertService('Disk');
        $this->link($dbId, $pingId);
        $this->link($webId, $pingId);
        $this->link($webId, $httpId);
        $this->link($dbId, $diskId);
        $this->login();

        $body = $this->request('GET', self::URI, ['query' => ['search' => $this->tag]])->toArray();

        self::assertResponseStatusCodeSame(200);
        self::assertSame(3, $body['totalItems']);
        $member = $body['member'];
        Assert::isList($member);
        Assert::allIsArray($member);
        self::assertSame(
            [
                ['id' => $diskId, 'name' => "db-{$this->tag} / Disk", 'host' => ['id' => $dbId, 'name' => "db-{$this->tag}"]],
                ['id' => $httpId, 'name' => "web-{$this->tag} / HTTP", 'host' => ['id' => $webId, 'name' => "web-{$this->tag}"]],
                ['id' => $pingId, 'name' => "web-{$this->tag} / Ping", 'host' => ['id' => $webId, 'name' => "web-{$this->tag}"]],
            ],
            $this->withoutJsonLdKeys($member),
        );
        self::assertSame("/api/configuration/services/{$diskId}", $member[0]['@id']);
    }

    public function testARestrictedUserGetsEachServiceOnTheLowestHostTheirAccessGroupsGrant(): void
    {
        $webId = $this->insertHost("web-{$this->tag}");
        $dbId = $this->insertHost("db-{$this->tag}");
        $pingId = $this->insertService('Ping');
        $this->link($webId, $pingId);
        $this->link($dbId, $pingId);
        $this->link($webId, $this->insertService('HTTP'));
        $user = $this->loginAsServiceGroupUser($this->connection, self::ACL_ACCESS_READ_WRITE, $this->tag);
        $this->grantPair($user['accessGroupId'], $dbId, $pingId);

        self::assertSame(["db-{$this->tag} / Ping"], $this->names(['search' => $this->tag]));
    }

    public function testAnEmptySearchIsIgnored(): void
    {
        $this->link($this->insertHost("web-{$this->tag}"), $this->insertService('HTTP'));
        $this->login();

        $all = $this->request('GET', self::URI)->toArray();
        $emptySearch = $this->request('GET', self::URI, ['query' => ['search' => '']])->toArray();

        self::assertResponseStatusCodeSame(200);
        self::assertGreaterThanOrEqual(1, $all['totalItems']);
        self::assertSame($all['totalItems'], $emptySearch['totalItems']);
    }

    public function testTheSearchMatchesTheHostOrTheServiceAndPaginates(): void
    {
        $webId = $this->insertHost("web-{$this->tag}");
        $dbId = $this->insertHost("db-{$this->tag}");
        $this->link($webId, $this->insertService("ping-{$this->tag}"));
        $this->link($dbId, $this->insertService("http-{$this->tag}"));
        $this->link($dbId, $this->insertService("ssh-{$this->tag}"));
        $this->login();

        self::assertSame(["web-{$this->tag} / ping-{$this->tag}"], $this->names(['search' => "web-{$this->tag}"]));
        self::assertSame(["db-{$this->tag} / http-{$this->tag}"], $this->names(['search' => "http-{$this->tag}"]));

        $page = $this->request('GET', self::URI, ['query' => ['search' => $this->tag, 'page' => '2', 'itemsPerPage' => '2']])->toArray();
        self::assertResponseStatusCodeSame(200);
        self::assertSame(3, $page['totalItems']);
        Assert::isList($page['member']);
        self::assertSame(["web-{$this->tag} / ping-{$this->tag}"], array_column($page['member'], 'name'));
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function provideBadParameters(): iterable
    {
        yield 'search as an array' => [['search' => ['lk' => 'web']]];

        yield 'page not positive' => [['page' => '0']];
    }

    /**
     * @param array<string, mixed> $query
     */
    #[DataProvider('provideBadParameters')]
    public function testABadParameterIsABadRequest(array $query): void
    {
        $this->login();

        $this->request('GET', self::URI, ['query' => $query]);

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
