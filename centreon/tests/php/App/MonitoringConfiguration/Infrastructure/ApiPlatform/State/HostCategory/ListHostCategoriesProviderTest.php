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

namespace Tests\App\MonitoringConfiguration\Infrastructure\ApiPlatform\State\HostCategory;

use App\MonitoringConfiguration\Infrastructure\ApiPlatform\Resource\HostCategory\HostCategoryResource;
use Doctrine\DBAL\Connection;
use Symfony\Component\Uid\Uuid;
use Tests\App\MonitoringConfiguration\Infrastructure\ApiPlatform\GrantsHostCategoryTopologyRole;
use Tests\App\Shared\ApiTestCase;

final class ListHostCategoriesProviderTest extends ApiTestCase
{
    use GrantsHostCategoryTopologyRole;
    private const BASE_ENDPOINT = '/api/configuration/host_categories';

    private Connection $connection;

    private Connection $realTimeConnection;

    private string $tag;

    protected function setUp(): void
    {
        parent::setUp();

        /** @var Connection $connection */
        $connection = self::getContainer()->get('doctrine.dbal.default_connection');
        $this->connection = $connection;

        /** @var Connection $realTimeConnection */
        $realTimeConnection = self::getContainer()->get('doctrine.dbal.realtime_connection');
        $this->realTimeConnection = $realTimeConnection;

        $this->tag = Uuid::v4()->toRfc4122();
    }

    public function testItListsHostCategoriesWithTheirColumnsAndHostCounts(): void
    {
        $categoryId = $this->insertHostCategory("cat-A-{$this->tag}", alias: 'Linux servers', activate: '0');
        $this->link($categoryId, $this->insertHost("on-{$this->tag}", activate: '1'));
        $this->link($categoryId, $this->insertHost("off-{$this->tag}", activate: '0'));
        $this->link($categoryId, $this->insertHost("tpl-{$this->tag}", register: '0'));

        $this->login();

        $response = $this->request('GET', self::BASE_ENDPOINT, ['query' => ['name' => ['lk' => "cat-A-{$this->tag}"]]]);
        self::assertResponseIsSuccessful();
        self::assertMatchesResourceCollectionJsonSchema(HostCategoryResource::class);

        /** @var list<array<string, mixed>> $member */
        $member = $response->toArray()['member'];
        self::assertEqualsCanonicalizing(
            ['@id', '@type', 'id', 'name', 'alias', 'activated', 'enabled_hosts_count', 'disabled_hosts_count'],
            array_keys($member[0]),
        );
        self::assertEquals(
            ['id' => $categoryId, 'name' => "cat-A-{$this->tag}", 'alias' => 'Linux servers', 'activated' => false, 'enabled_hosts_count' => 1, 'disabled_hosts_count' => 1],
            array_diff_key($member[0], ['@id' => true, '@type' => true]),
        );
    }

    public function testItGivesEachListedCategoryItsOwnHostCounts(): void
    {
        $twoEnabledId = $this->insertHostCategory("cnt-A-{$this->tag}");
        $this->link($twoEnabledId, $this->insertHost("cnt-on-1-{$this->tag}", activate: '1'));
        $this->link($twoEnabledId, $this->insertHost("cnt-on-2-{$this->tag}", activate: '1'));
        $oneDisabledId = $this->insertHostCategory("cnt-B-{$this->tag}");
        $this->link($oneDisabledId, $this->insertHost("cnt-off-{$this->tag}", activate: '0'));

        $this->login();

        $response = $this->request('GET', self::BASE_ENDPOINT, ['query' => ['search' => "-{$this->tag}", 'name' => ['lk' => 'cnt-']]]);
        self::assertResponseIsSuccessful();

        /** @var list<array{name: string, enabled_hosts_count: int, disabled_hosts_count: int}> $members */
        $members = $response->toArray()['member'];
        self::assertSame(
            [
                "cnt-A-{$this->tag}" => [2, 0],
                "cnt-B-{$this->tag}" => [0, 1],
            ],
            array_column(
                array_map(static fn (array $member): array => [$member['name'], [$member['enabled_hosts_count'], $member['disabled_hosts_count']]], $members),
                1,
                0,
            ),
        );
    }

    public function testItRequiresAuthentication(): void
    {
        $this->request('GET', self::BASE_ENDPOINT);
        self::assertResponseStatusCodeSame(401);
    }

    public function testItIsForbiddenWithoutTheHostCategoriesPage(): void
    {
        $this->loginWithoutHostCategoriesPage($this->connection, $this->tag);

        $this->request('GET', self::BASE_ENDPOINT);
        self::assertResponseStatusCodeSame(403);
    }

    public function testItExcludesSeveritiesFromListing(): void
    {
        $this->insertHostCategory("cat-{$this->tag}");
        $this->insertHostCategory("sev-{$this->tag}", level: 1);

        $this->login();

        // both share the hostcategories table; only the levelless category is a host category
        $response = $this->request('GET', self::BASE_ENDPOINT, ['query' => ['name' => ['lk' => "{$this->tag}"]]]);
        self::assertResponseIsSuccessful();
        self::assertSame(["cat-{$this->tag}"], $this->names($response->toArray()));
    }

    public function testItSearchesTheNameOrTheAliasAndFiltersByAliasAndStatus(): void
    {
        $this->insertHostCategory("srch-A-{$this->tag}", alias: "first-{$this->tag}");
        $this->insertHostCategory("srch-B-{$this->tag}", alias: "second-{$this->tag}", activate: '0');

        $this->login();

        $search = $this->request('GET', self::BASE_ENDPOINT, ['query' => ['search' => "second-{$this->tag}"]]);
        self::assertSame(["srch-B-{$this->tag}"], $this->names($search->toArray()));

        $alias = $this->request('GET', self::BASE_ENDPOINT, ['query' => ['alias' => ['lk' => "first-{$this->tag}"]]]);
        self::assertSame(["srch-A-{$this->tag}"], $this->names($alias->toArray()));

        $disabled = $this->request('GET', self::BASE_ENDPOINT, ['query' => ['search' => $this->tag, 'activated' => 'false']]);
        self::assertSame(["srch-B-{$this->tag}"], $this->names($disabled->toArray()));
    }

    public function testItSortsByNameAscendingByDefaultAndOnRequest(): void
    {
        $this->insertHostCategory("sort-B-{$this->tag}");
        $this->insertHostCategory("sort-A-{$this->tag}");

        $this->login();

        $default = $this->request('GET', self::BASE_ENDPOINT, ['query' => ['search' => $this->tag]]);
        self::assertSame(["sort-A-{$this->tag}", "sort-B-{$this->tag}"], $this->names($default->toArray()));

        $descending = $this->request('GET', self::BASE_ENDPOINT, ['query' => ['search' => $this->tag, 'sort' => ['name' => 'desc']]]);
        self::assertSame(["sort-B-{$this->tag}", "sort-A-{$this->tag}"], $this->names($descending->toArray()));
    }

    public function testItPaginatesHostCategories(): void
    {
        $this->insertHostCategory("pg-{$this->tag}-A");
        $this->insertHostCategory("pg-{$this->tag}-B");
        $this->insertHostCategory("pg-{$this->tag}-C");

        $this->login();

        // scope to our own rows via the name filter so pre-seeded categories cannot skew the total
        $response = $this->request('GET', self::BASE_ENDPOINT, [
            'query' => ['name' => ['lk' => "pg-{$this->tag}-"], 'page' => '1', 'itemsPerPage' => '2'],
        ]);
        self::assertResponseIsSuccessful();
        self::assertCount(2, (array) $response->toArray()['member']);
        self::assertEquals(3, $response->toArray()['totalItems']);
    }

    public function testARestrictedUserSeesTheGrantedCategoriesAndCountsOnlyTheHostsTheyCanSee(): void
    {
        $accessibleId = $this->insertHostCategory("acl-in-{$this->tag}");
        $this->insertHostCategory("acl-out-{$this->tag}");
        // a severity granted through the same resource must stay excluded (it is not a category)
        $severityId = $this->insertHostCategory("acl-sev-{$this->tag}", level: 1);
        $visibleHostId = $this->insertHost("acl-host-in-{$this->tag}");
        $this->link($accessibleId, $visibleHostId);
        $this->link($accessibleId, $this->insertHost("acl-host-out-{$this->tag}"));

        $user = $this->loginAsHostCategoryReader($this->connection, $this->tag);
        $this->grantHostCategories($this->connection, $user['accessGroupId'], [$accessibleId, $severityId], $this->tag);
        $this->grantHosts($this->realTimeConnection, $user['accessGroupId'], [$visibleHostId]);

        $response = $this->request('GET', self::BASE_ENDPOINT);
        self::assertResponseIsSuccessful();

        /** @var list<array<string, mixed>> $member */
        $member = $response->toArray()['member'];
        self::assertSame(["acl-in-{$this->tag}"], array_column($member, 'name'));
        self::assertSame(1, $member[0]['enabled_hosts_count']);
    }

    public function testItIgnoresAnEmptyNameFilter(): void
    {
        $this->insertHostCategory("empty-{$this->tag}");

        $this->login();

        // an empty "like" value must be ignored (not applied, not rejected, not a 500 from the VO)
        $this->request('GET', self::BASE_ENDPOINT, ['query' => ['name' => ['lk' => '']]]);
        self::assertResponseIsSuccessful();
    }

    public function testItFiltersByANameOfLiteralZero(): void
    {
        $this->insertHostCategory('0');

        $this->login();

        // "0" is a legitimate name; the criteria's Assert::stringNotEmpty must not reject it
        $response = $this->request('GET', self::BASE_ENDPOINT, ['query' => ['name' => ['lk' => '0']]]);
        self::assertResponseIsSuccessful();
        self::assertContains('0', $this->names($response->toArray()));
    }

    public function testItRejectsAScalarNameFilter(): void
    {
        $this->login();

        $this->request('GET', self::BASE_ENDPOINT, ['query' => ['name' => "cat-{$this->tag}"]]);
        self::assertResponseStatusCodeSame(400);
    }

    public function testItRejectsANonBooleanStatusFilter(): void
    {
        $this->login();

        $this->request('GET', self::BASE_ENDPOINT, ['query' => ['activated' => 'maybe']]);
        self::assertResponseStatusCodeSame(400);
    }

    public function testItRejectsAnUnknownSortField(): void
    {
        $this->login();

        $this->request('GET', self::BASE_ENDPOINT, ['query' => ['sort' => ['alias' => 'asc']]]);
        self::assertResponseStatusCodeSame(400);
    }

    public function testItRejectsZeroItemsPerPage(): void
    {
        $this->login();

        $this->request('GET', self::BASE_ENDPOINT, ['query' => ['itemsPerPage' => '0']]);
        self::assertResponseStatusCodeSame(400);
    }

    /**
     * @param array<array-key, mixed> $collection
     *
     * @return list<mixed>
     */
    private function names(array $collection): array
    {
        return array_column((array) $collection['member'], 'name');
    }

    private function insertHostCategory(string $name, ?int $level = null, ?string $alias = null, string $activate = '1'): int
    {
        // a host category with a level is a host "severity"; a levelless one is a regular category
        $this->connection->insert('hostcategories', ['hc_name' => $name, 'hc_alias' => $alias, 'hc_activate' => $activate, 'level' => $level]);

        return (int) $this->connection->lastInsertId();
    }

    /**
     * @param '0'|'1' $register
     * @param '0'|'1' $activate
     */
    private function insertHost(string $name, string $register = '1', string $activate = '1'): int
    {
        $this->connection->insert('host', ['host_name' => $name, 'host_register' => $register, 'host_activate' => $activate]);

        return (int) $this->connection->lastInsertId();
    }

    private function link(int $categoryId, int $hostId): void
    {
        $this->connection->insert('hostcategories_relation', ['hostcategories_hc_id' => $categoryId, 'host_host_id' => $hostId]);
    }
}
