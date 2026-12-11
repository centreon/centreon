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

namespace Tests\App\MonitoringConfiguration\Infrastructure\ApiPlatform\State\ServiceGroup;

use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Uid\Uuid;
use Tests\App\MonitoringConfiguration\Infrastructure\ApiPlatform\GrantsServiceGroupTopologyRole;
use Tests\App\Shared\ApiTestCase;
use Webmozart\Assert\Assert;

final class ListServiceGroupsProviderTest extends ApiTestCase
{
    use GrantsServiceGroupTopologyRole;
    private const URI = '/api/configuration/service_groups';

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

    public function testItIsForbiddenWithoutTheServiceGroupsPage(): void
    {
        $this->loginAsServiceGroupUser($this->connection, accessRight: null, tag: $this->tag);

        $response = $this->request('GET', self::URI);

        self::assertResponseStatusCodeSame(403);
        self::assertSame('You are not allowed to list service groups', $response->toArray(false)['message']);
    }

    public function testItListsTheServiceGroupsByNameWithTheirAliasAndStatus(): void
    {
        $this->insertServiceGroup("b-{$this->tag}", alias: 'Databases', activate: '0');
        $id = $this->insertServiceGroup("a-{$this->tag}", alias: 'Web services');
        $this->insertServiceGroup("c-{$this->tag}", alias: null);
        $this->login();

        $body = $this->request('GET', self::URI, ['query' => ['name' => ['lk' => $this->tag]]])->toArray();

        self::assertResponseStatusCodeSame(200);
        self::assertSame(3, $body['totalItems']);
        $member = $body['member'];
        Assert::isList($member);
        Assert::allIsArray($member);
        self::assertSame(
            [
                ['@id' => "/api/configuration/service_groups/{$id}", 'id' => $id, 'name' => "a-{$this->tag}", 'alias' => 'Web services', 'activated' => true],
                ['name' => "b-{$this->tag}", 'alias' => 'Databases', 'activated' => false],
                // an unset alias is left out
                ['name' => "c-{$this->tag}", 'activated' => true],
            ],
            [
                array_intersect_key($member[0], array_flip(['@id', 'id', 'name', 'alias', 'activated'])),
                array_intersect_key($member[1], array_flip(['name', 'alias', 'activated'])),
                array_intersect_key($member[2], array_flip(['name', 'alias', 'activated'])),
            ],
        );
        self::assertEqualsCanonicalizing(['@id', '@type', 'id', 'name', 'alias', 'activated'], array_keys($member[0]));
    }

    public function testTheFiltersTheSortAndThePaginationCombine(): void
    {
        $this->insertServiceGroup("web-1-{$this->tag}", alias: 'Front');
        $this->insertServiceGroup("front-{$this->tag}", alias: 'Web services');
        $this->insertServiceGroup("web-2-{$this->tag}", alias: 'Back', activate: '0');
        $this->insertServiceGroup("db-{$this->tag}", alias: 'Databases');
        $this->login();

        $query = ['name' => ['lk' => $this->tag], 'search' => 'web', 'sort' => ['name' => 'desc']];
        self::assertSame(["web-2-{$this->tag}", "web-1-{$this->tag}", "front-{$this->tag}"], $this->names($query));
        self::assertSame(["web-1-{$this->tag}", "front-{$this->tag}"], $this->names([...$query, 'activated' => 'true']));
        self::assertSame(["front-{$this->tag}"], $this->names([...$query, 'alias' => ['lk' => 'services']]));
        self::assertSame(["web-2-{$this->tag}"], $this->names([...$query, 'activated' => 'false']));
        self::assertSame(
            ["web-1-{$this->tag}", "front-{$this->tag}", "web-2-{$this->tag}"],
            $this->names(['name' => ['lk' => $this->tag], 'search' => 'web', 'sort' => ['activated' => 'desc', 'name' => 'desc']]),
        );

        $page = $this->request('GET', self::URI, ['query' => [...$query, 'page' => '2', 'itemsPerPage' => '2']])->toArray();
        self::assertSame(3, $page['totalItems']);
        Assert::isList($page['member']);
        self::assertSame(["front-{$this->tag}"], array_column($page['member'], 'name'));
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function provideEmptyTextFilters(): iterable
    {
        yield 'search' => [['search' => '']];

        yield 'name[lk]' => [['name' => ['lk' => '']]];

        yield 'alias[lk]' => [['alias' => ['lk' => '']]];
    }

    /**
     * @param array<string, mixed> $emptyFilter
     */
    #[DataProvider('provideEmptyTextFilters')]
    public function testAnEmptyTextFilterIsIgnored(array $emptyFilter): void
    {
        $this->insertServiceGroup("a-{$this->tag}", alias: "alias-{$this->tag}");
        $this->insertServiceGroup("b-{$this->tag}", alias: "alias-{$this->tag}");
        $this->login();

        // the tag stays filtered on through the other text filter
        $tagFilter = isset($emptyFilter['name']) ? ['alias' => ['lk' => $this->tag]] : ['name' => ['lk' => $this->tag]];

        self::assertSame(["a-{$this->tag}", "b-{$this->tag}"], $this->names([...$tagFilter, ...$emptyFilter]));
    }

    /**
     * @return iterable<string, array{int}>
     */
    public static function provideAccessRights(): iterable
    {
        yield 'read-only' => [self::ACL_ACCESS_READ_ONLY];

        yield 'read-write' => [self::ACL_ACCESS_READ_WRITE];
    }

    #[DataProvider('provideAccessRights')]
    public function testARestrictedUserListsOnlyTheGroupsTheirAccessGroupsGrant(int $accessRight): void
    {
        $this->insertServiceGroup("a-{$this->tag}");
        $grantedId = $this->insertServiceGroup("b-{$this->tag}", activate: '0');
        $user = $this->loginAsServiceGroupUser($this->connection, $accessRight, $this->tag);
        $this->grantServiceGroups($this->connection, $user['accessGroupId'], [$grantedId], $this->tag);

        self::assertSame(["b-{$this->tag}"], $this->names(['name' => ['lk' => $this->tag]]));
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function provideBadParameters(): iterable
    {
        yield 'page not positive' => [['page' => '0']];

        yield 'activated not a boolean' => [['activated' => 'maybe']];

        yield 'search as an array' => [['search' => ['lk' => 'web']]];

        yield 'name without operator' => [['name' => 'web']];

        yield 'sort on an unknown field' => [['sort' => ['alias' => 'asc']]];

        yield 'sort in an unknown direction' => [['sort' => ['name' => 'up']]];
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

    private function insertServiceGroup(string $name, ?string $alias = null, string $activate = '1'): int
    {
        $this->connection->insert('servicegroup', ['sg_name' => $name, 'sg_alias' => $alias, 'sg_activate' => $activate]);

        return (int) $this->connection->lastInsertId();
    }
}
