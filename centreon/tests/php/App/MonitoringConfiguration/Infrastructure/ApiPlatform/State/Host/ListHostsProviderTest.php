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

namespace Tests\App\MonitoringConfiguration\Infrastructure\ApiPlatform\State\Host;

use App\MonitoringConfiguration\Infrastructure\ApiPlatform\Resource\Host\HostResource;
use App\Security\Domain\Aggregate\Credential;
use App\Security\Domain\Repository\AccessGroupRepository;
use App\Security\Domain\Repository\CredentialRepository;
use App\Security\Infrastructure\Dbal\CredentialTransformer;
use App\Security\Infrastructure\Dbal\DbalCredentialRepository;
use App\Shared\Infrastructure\TransformerInterface;
use Doctrine\DBAL\Connection;
use Tests\App\Shared\ApiTestCase;
use Webmozart\Assert\Assert;

/**
 * @phpstan-import-type RowTypeAlias from DbalCredentialRepository
 */
final class ListHostsProviderTest extends ApiTestCase
{
    private const BASE_ENDPOINT = '/api/configuration/hosts';

    private Connection $connection;

    private Connection $realTimeConnection;

    protected function setUp(): void
    {
        parent::setUp();

        /** @var Connection $connection */
        $connection = self::getContainer()->get('doctrine.dbal.default_connection');
        $this->connection = $connection;

        /** @var Connection $realTimeConnection */
        $realTimeConnection = self::getContainer()->get('doctrine.dbal.realtime_connection');
        $this->realTimeConnection = $realTimeConnection;
    }

    public function testItRequiresAuthentication(): void
    {
        $this->request('GET', self::BASE_ENDPOINT);
        self::assertResponseStatusCodeSame(401);
    }

    public function testItIsForbiddenForUserWithoutSufficientAcl(): void
    {
        $username = bin2hex(random_bytes(8));
        $this->createApiUser($this->connection, $username, admin: false);
        $this->login($username);

        $this->request('GET', self::BASE_ENDPOINT);
        self::assertResponseStatusCodeSame(403);
    }

    public function testItListsHostsAsAdminWithPollerAndTemplates(): void
    {
        $pollerId = $this->insertPoller('Central');
        $templateId = $this->insertHostTemplate('generic-active-host');
        $hostId = $this->insertHost('server-01', $pollerId, alias: 'srv01');
        $this->linkHostToTemplate($hostId, $templateId);

        $this->login();

        $this->request('GET', self::BASE_ENDPOINT);
        self::assertResponseIsSuccessful();
        self::assertMatchesResourceCollectionJsonSchema(HostResource::class);
        self::assertJsonContains([
            'member' => [
                [
                    'id' => $hostId,
                    'name' => 'server-01',
                    'alias' => 'srv01',
                    'address' => '127.0.0.1',
                    'poller' => ['id' => $pollerId, 'name' => 'Central'],
                    'templates' => [
                        ['id' => $templateId, 'name' => 'generic-active-host'],
                    ],
                    'activated' => true,
                ],
            ],
        ]);
    }

    public function testItIncludesTheHostIconWhenSet(): void
    {
        $pollerId = $this->insertPoller('Central');
        $dirId = $this->insertImageFolder('dir');
        $imgId = $this->insertImage('server.png');
        $this->linkImageToFolder($imgId, $dirId);
        $this->insertHost('iconed-host', $pollerId, iconId: $imgId);

        $this->login();

        $this->request('GET', self::BASE_ENDPOINT);
        self::assertResponseIsSuccessful();
        self::assertJsonContains([
            'member' => [
                ['icon' => ['id' => $imgId, 'name' => 'server.png', 'url' => '/img/media/dir/server.png']],
            ],
        ]);
    }

    public function testItIncludesAnIconLegacyStoredInADottedFolderOrUnderASpacedName(): void
    {
        $pollerId = $this->insertPoller('Central');
        $tag = bin2hex(random_bytes(4));
        $routerId = $this->insertImage('router.png');
        $this->linkImageToFolder($routerId, $this->insertImageFolder("cisco.v2-{$tag}"));
        $spacedId = $this->insertImage(' switch.png ');
        $this->linkImageToFolder($spacedId, $this->insertImageFolder("dir-{$tag}"));
        $this->insertHost("router-{$tag}", $pollerId, iconId: $routerId);
        $this->insertHost("switch-{$tag}", $pollerId, iconId: $spacedId);

        $this->login();

        $response = $this->request('GET', self::BASE_ENDPOINT, ['query' => ['name' => ['lk' => $tag]]]);
        self::assertResponseIsSuccessful();

        /** @var list<array{name: string, icon?: array{id: int, name: string, url: string}}> $member */
        $member = $response->toArray()['member'];
        $icons = [];
        foreach ($member as $host) {
            $icons[$host['name']] = array_diff_key($host['icon'] ?? [], ['@type' => true, '@id' => true]);
        }
        ksort($icons);
        self::assertSame(
            [
                "router-{$tag}" => ['id' => $routerId, 'name' => 'router.png', 'url' => "/img/media/cisco.v2-{$tag}/router.png"],
                // the stored name is trimmed, as before the image management
                "switch-{$tag}" => ['id' => $spacedId, 'name' => 'switch.png', 'url' => "/img/media/dir-{$tag}/switch.png"],
            ],
            $icons,
        );
    }

    public function testItOmitsTheIconKeyWhenTheHostHasNoIcon(): void
    {
        $pollerId = $this->insertPoller('Central');
        $this->insertHost('no-icon-host', $pollerId);

        $this->login();

        // scoped by name: a pre-seeded host may now legitimately inherit an icon from its templates
        $response = $this->request('GET', self::BASE_ENDPOINT, ['query' => ['name' => ['lk' => 'no-icon-host']]]);
        self::assertResponseIsSuccessful();

        /** @var list<array<string, mixed>> $member */
        $member = $response->toArray()['member'];
        self::assertArrayNotHasKey('icon', $member[0]);
    }

    public function testItInheritsTheIconFromTheHostTemplatesWhenTheHostHasNone(): void
    {
        $pollerId = $this->insertPoller('Central');
        $dirId = $this->insertImageFolder('dir');
        $imgId = $this->insertImage('template.png');
        $this->linkImageToFolder($imgId, $dirId);
        $templateId = $this->insertHostTemplate('iconed-template', iconId: $imgId);
        $hostId = $this->insertHost('inheriting-host', $pollerId);
        $this->linkHostToTemplate($hostId, $templateId);

        $this->login();

        // scoped by name so hosts pre-seeded in the database cannot shift the member order
        $this->request('GET', self::BASE_ENDPOINT, ['query' => ['name' => ['lk' => 'inheriting-host']]]);
        self::assertResponseIsSuccessful();
        self::assertJsonContains([
            'member' => [
                ['icon' => ['id' => $imgId, 'name' => 'template.png', 'url' => '/img/media/dir/template.png']],
            ],
        ]);
    }

    public function testItPrefersTheHostOwnIconOverTheInheritedOne(): void
    {
        $pollerId = $this->insertPoller('Central');
        $dirId = $this->insertImageFolder('dir');
        $hostImgId = $this->insertImage('host.png');
        $this->linkImageToFolder($hostImgId, $dirId);
        $templateImgId = $this->insertImage('template.png');
        $this->linkImageToFolder($templateImgId, $dirId);
        $templateId = $this->insertHostTemplate('iconed-template', iconId: $templateImgId);
        $hostId = $this->insertHost('iconed-host', $pollerId, iconId: $hostImgId);
        $this->linkHostToTemplate($hostId, $templateId);

        $this->login();

        $this->request('GET', self::BASE_ENDPOINT, ['query' => ['name' => ['lk' => 'iconed-host']]]);
        self::assertResponseIsSuccessful();
        self::assertJsonContains([
            'member' => [
                ['icon' => ['id' => $hostImgId, 'name' => 'host.png', 'url' => '/img/media/dir/host.png']],
            ],
        ]);
    }

    public function testItResolvesTheIconOfEachHostOfAPageIndependently(): void
    {
        $prefix = 'icon-mix-' . bin2hex(random_bytes(4));
        $pollerId = $this->insertPoller('Central');
        $dirId = $this->insertImageFolder('dir');
        $hostImgId = $this->insertImage('host.png');
        $this->linkImageToFolder($hostImgId, $dirId);
        $templateImgId = $this->insertImage('template.png');
        $this->linkImageToFolder($templateImgId, $dirId);
        $templateId = $this->insertHostTemplate('iconed-template', iconId: $templateImgId);
        $this->insertHost("{$prefix}-own", $pollerId, iconId: $hostImgId);
        $inheritingHostId = $this->insertHost("{$prefix}-inherited", $pollerId);
        $this->linkHostToTemplate($inheritingHostId, $templateId);
        $this->insertHost("{$prefix}-none", $pollerId);

        $this->login();

        $response = $this->request('GET', self::BASE_ENDPOINT, ['query' => ['name' => ['lk' => $prefix]]]);
        self::assertResponseIsSuccessful();

        /** @var list<array{name: string, icon?: array{id: int}}> $member */
        $member = $response->toArray()['member'];
        $iconIdsByName = [];
        foreach ($member as $host) {
            $iconIdsByName[$host['name']] = $host['icon']['id'] ?? null;
        }
        ksort($iconIdsByName);

        // the host without icon nor template proves the no-template path yields no icon
        self::assertSame(
            ["{$prefix}-inherited" => $templateImgId, "{$prefix}-none" => null, "{$prefix}-own" => $hostImgId],
            $iconIdsByName,
        );
    }

    public function testItOmitsTheAliasKeyWhenTheHostHasNoAlias(): void
    {
        // ApiPlatform's skip_null_values defaults to true and drops a null field from the
        // response entirely rather than serializing it as null — the accepted platform-wide
        // convention here, confirmed for this endpoint rather than overridden per-resource.
        $pollerId = $this->insertPoller('Central');
        $this->insertHost('server-02', $pollerId, alias: '');

        $this->login();

        $response = $this->request('GET', self::BASE_ENDPOINT);
        self::assertResponseIsSuccessful();

        /** @var list<array<string, mixed>> $member */
        $member = $response->toArray()['member'];
        self::assertArrayNotHasKey('alias', $member[0]);
    }

    public function testItFiltersHostsByNameUsingLikeOperator(): void
    {
        $pollerId = $this->insertPoller('Central');
        $this->insertHost('web-frontend', $pollerId);
        $this->insertHost('database-backend', $pollerId);

        $this->login();

        $response = $this->request('GET', self::BASE_ENDPOINT, ['query' => ['name' => ['lk' => 'front']]]);
        self::assertResponseIsSuccessful();
        self::assertCount(1, (array) $response->toArray()['member']);
        self::assertJsonContains(['member' => [['name' => 'web-frontend']]]);
    }

    public function testItFiltersHostsByActivatedStatus(): void
    {
        $pollerId = $this->insertPoller('Central');
        $this->insertHost('active-host', $pollerId, activated: true);
        $this->insertHost('inactive-host', $pollerId, activated: false);

        $this->login();

        $response = $this->request('GET', self::BASE_ENDPOINT, ['query' => ['activated' => 'false']]);
        self::assertResponseIsSuccessful();
        self::assertCount(1, (array) $response->toArray()['member']);
        self::assertJsonContains(['member' => [['name' => 'inactive-host']]]);
    }

    public function testItFiltersHostsByTemplateId(): void
    {
        $pollerId = $this->insertPoller('Central');
        $templateId = $this->insertHostTemplate('generic-active-host');
        $matchingId = $this->insertHost('host-with-template', $pollerId);
        $this->linkHostToTemplate($matchingId, $templateId);
        $this->insertHost('host-without-template', $pollerId);

        $this->login();

        $response = $this->request('GET', self::BASE_ENDPOINT, ['query' => ['template_id' => (string) $templateId]]);
        self::assertResponseIsSuccessful();
        self::assertCount(1, (array) $response->toArray()['member']);
        self::assertJsonContains(['member' => [['name' => 'host-with-template']]]);
    }

    public function testItFiltersHostsByGroupId(): void
    {
        $pollerId = $this->insertPoller('Central');
        $groupId = $this->insertHostGroup('Linux-Servers');
        $matchingId = $this->insertHost('grouped-host', $pollerId);
        $this->linkHostToGroup($matchingId, $groupId);
        $this->insertHost('ungrouped-host', $pollerId);

        $this->login();

        $response = $this->request('GET', self::BASE_ENDPOINT, ['query' => ['group_id' => (string) $groupId]]);
        self::assertResponseIsSuccessful();
        self::assertCount(1, (array) $response->toArray()['member']);
        self::assertJsonContains(['member' => [['name' => 'grouped-host']]]);
    }

    public function testItFiltersHostsByPollerId(): void
    {
        $pollerOneId = $this->insertPoller('Central');
        $pollerTwoId = $this->insertPoller('Remote-Poller');
        $this->insertHost('on-poller-one', $pollerOneId);
        $this->insertHost('on-poller-two', $pollerTwoId);

        $this->login();

        $response = $this->request('GET', self::BASE_ENDPOINT, ['query' => ['poller_id' => (string) $pollerOneId]]);
        self::assertResponseIsSuccessful();
        self::assertCount(1, (array) $response->toArray()['member']);
        self::assertJsonContains(['member' => [['name' => 'on-poller-one']]]);
    }

    public function testItPaginatesHosts(): void
    {
        $pollerId = $this->insertPoller('Central');
        $this->insertHost('host-1', $pollerId);
        $this->insertHost('host-2', $pollerId);
        $this->insertHost('host-3', $pollerId);

        $this->login();

        $response = $this->request('GET', self::BASE_ENDPOINT, ['query' => ['page' => '2', 'itemsPerPage' => '1']]);
        self::assertResponseIsSuccessful();
        self::assertCount(1, (array) $response->toArray()['member']);
        self::assertEquals(3, $response->toArray()['totalItems']);
    }

    public function testItRestrictsListingToAccessibleHostsForARestrictedUser(): void
    {
        $pollerId = $this->insertPoller('Central');
        $accessibleId = $this->insertHost('accessible-host', $pollerId);
        $this->insertHost('restricted-host', $pollerId);

        $username = bin2hex(random_bytes(8));
        $contactId = $this->createNonAdminContact($username);
        $aclGroupId = $this->grantHostReadTopologyRole($contactId);
        $this->realTimeConnection->insert('centreon_acl', ['group_id' => $aclGroupId, 'host_id' => $accessibleId]);

        $this->login($username);

        $response = $this->request('GET', self::BASE_ENDPOINT);
        self::assertResponseIsSuccessful();
        self::assertCount(1, (array) $response->toArray()['member']);
        self::assertJsonContains(['member' => [['name' => 'accessible-host']]]);
    }

    public function testItIncludesAllHostsForCustomerAdminAclMemberOnCloudPlatform(): void
    {
        $pollerId = $this->insertPoller('Central');
        $accessibleId = $this->insertHost('accessible-host', $pollerId);
        $this->insertHost('other-host', $pollerId);

        $username = bin2hex(random_bytes(8));
        $contactId = $this->createNonAdminContact($username);
        $aclGroupId = $this->grantHostReadTopologyRole($contactId);
        $this->realTimeConnection->insert('centreon_acl', ['group_id' => $aclGroupId, 'host_id' => $accessibleId]);
        $this->addContactToCustomerAdminAclGroup($contactId);
        $this->forceCloudPlatform();

        $this->login($username);

        $response = $this->request('GET', self::BASE_ENDPOINT);
        self::assertResponseIsSuccessful();
        self::assertCount(2, (array) $response->toArray()['member']);
    }

    public function testItRestrictsCustomerAdminAclMemberOnPremPlatform(): void
    {
        $pollerId = $this->insertPoller('Central');
        $accessibleId = $this->insertHost('accessible-host', $pollerId);
        $this->insertHost('other-host', $pollerId);

        $username = bin2hex(random_bytes(8));
        $contactId = $this->createNonAdminContact($username);
        $aclGroupId = $this->grantHostReadTopologyRole($contactId);
        $this->realTimeConnection->insert('centreon_acl', ['group_id' => $aclGroupId, 'host_id' => $accessibleId]);
        $this->addContactToCustomerAdminAclGroup($contactId);
        $this->forceOnPremPlatform();

        $this->login($username);

        $response = $this->request('GET', self::BASE_ENDPOINT);
        self::assertResponseIsSuccessful();
        self::assertCount(1, (array) $response->toArray()['member']);
        self::assertJsonContains(['member' => [['name' => 'accessible-host']]]);
    }

    public function testItRejectsZeroItemsPerPage(): void
    {
        $pollerId = $this->insertPoller('Central');
        $this->insertHost('any-host', $pollerId);

        $this->login();

        $this->request('GET', self::BASE_ENDPOINT, ['query' => ['itemsPerPage' => '0']]);
        self::assertResponseStatusCodeSame(400);
    }

    public function testItRejectsAScalarNameFilter(): void
    {
        $pollerId = $this->insertPoller('Central');
        $this->insertHost('any-host', $pollerId);

        $this->login();

        $this->request('GET', self::BASE_ENDPOINT, ['query' => ['name' => 'any-host']]);
        self::assertResponseStatusCodeSame(400);
    }

    public function testItRejectsANonNumericTemplateIdFilter(): void
    {
        $pollerId = $this->insertPoller('Central');
        $this->insertHost('any-host', $pollerId);

        $this->login();

        $this->request('GET', self::BASE_ENDPOINT, ['query' => ['template_id' => 'not-a-number']]);
        self::assertResponseStatusCodeSame(400);
    }

    public function testItRejectsANonBooleanActivatedFilter(): void
    {
        $pollerId = $this->insertPoller('Central');
        $this->insertHost('any-host', $pollerId);

        $this->login();

        $this->request('GET', self::BASE_ENDPOINT, ['query' => ['activated' => 'not-a-boolean']]);
        self::assertResponseStatusCodeSame(400);
    }

    public function testItSortsHostsByNameInBothDirections(): void
    {
        $pollerId = $this->insertPoller('Central');
        $this->insertHost('sort-b-host', $pollerId);
        $this->insertHost('sort-a-host', $pollerId);
        $this->insertHost('sort-c-host', $pollerId);

        $this->login();

        self::assertSame(
            ['sort-a-host', 'sort-b-host', 'sort-c-host'],
            $this->listSortedHostNames(['name' => 'asc'])
        );
        self::assertSame(
            ['sort-c-host', 'sort-b-host', 'sort-a-host'],
            $this->listSortedHostNames(['name' => 'desc'])
        );
    }

    public function testItSortsHostsByAlias(): void
    {
        $pollerId = $this->insertPoller('Central');
        $this->insertHost('sort-host-1', $pollerId, alias: 'zulu');
        $this->insertHost('sort-host-2', $pollerId, alias: 'alpha');

        $this->login();

        self::assertSame(['sort-host-2', 'sort-host-1'], $this->listSortedHostNames(['alias' => 'asc']));
        self::assertSame(['sort-host-1', 'sort-host-2'], $this->listSortedHostNames(['alias' => 'desc']));
    }

    public function testItSortsHostsByAddress(): void
    {
        $pollerId = $this->insertPoller('Central');
        $this->insertHost('sort-host-1', $pollerId, address: '10.0.0.9');
        $this->insertHost('sort-host-2', $pollerId, address: '10.0.0.1');

        $this->login();

        self::assertSame(['sort-host-2', 'sort-host-1'], $this->listSortedHostNames(['address' => 'asc']));
        self::assertSame(['sort-host-1', 'sort-host-2'], $this->listSortedHostNames(['address' => 'desc']));
    }

    public function testItSortsHostsByActivationStatus(): void
    {
        $pollerId = $this->insertPoller('Central');
        $this->insertHost('sort-host-1', $pollerId, activated: true);
        $this->insertHost('sort-host-2', $pollerId, activated: false);

        $this->login();

        self::assertSame(['sort-host-2', 'sort-host-1'], $this->listSortedHostNames(['activated' => 'asc']));
        self::assertSame(['sort-host-1', 'sort-host-2'], $this->listSortedHostNames(['activated' => 'desc']));
    }

    public function testItSortsHostsOnSeveralFieldsInTheOrderOfTheRequest(): void
    {
        $pollerId = $this->insertPoller('Central');
        $this->insertHost('sort-host-b', $pollerId, address: '10.0.0.1');
        $this->insertHost('sort-host-a', $pollerId, address: '10.0.0.1');
        $this->insertHost('sort-host-c', $pollerId, address: '10.0.0.2');

        $this->login();

        // the address decides first, the name only breaks the ties
        self::assertSame(
            ['sort-host-b', 'sort-host-a', 'sort-host-c'],
            $this->listSortedHostNames(['address' => 'asc', 'name' => 'desc'])
        );
        self::assertSame(
            ['sort-host-c', 'sort-host-a', 'sort-host-b'],
            $this->listSortedHostNames(['address' => 'desc', 'name' => 'asc'])
        );
    }

    public function testItDoesNotRepeatOrSkipAHostAcrossPagesWhenTheSortedValuesAreEqual(): void
    {
        $pollerId = $this->insertPoller('Central');
        foreach (['sort-host-a', 'sort-host-b', 'sort-host-c', 'sort-host-d', 'sort-host-e'] as $name) {
            $this->insertHost($name, $pollerId, alias: 'same-alias');
        }

        $this->login();

        $names = [];
        foreach (['1', '2', '3'] as $page) {
            $response = $this->request('GET', self::BASE_ENDPOINT, ['query' => [
                'name' => ['lk' => 'sort-host-'],
                'sort' => ['alias' => 'asc'],
                'itemsPerPage' => '2',
                'page' => $page,
            ]]);
            self::assertResponseIsSuccessful();

            /** @var list<array{name: string}> $members */
            $members = $response->toArray()['member'];
            array_push($names, ...array_column($members, 'name'));
        }

        // equal aliases: only the host id tie-breaker keeps the pages consistent with each other
        self::assertCount(5, $names);
        self::assertCount(5, array_unique($names));
    }

    public function testItKeepsTheSortAcrossPages(): void
    {
        $pollerId = $this->insertPoller('Central');
        $this->insertHost('sort-b-host', $pollerId);
        $this->insertHost('sort-a-host', $pollerId);
        $this->insertHost('sort-c-host', $pollerId);

        $this->login();

        $response = $this->request('GET', self::BASE_ENDPOINT, ['query' => [
            'name' => ['lk' => 'sort-'],
            'sort' => ['name' => 'desc'],
            'itemsPerPage' => '2',
            'page' => '2',
        ]]);
        self::assertResponseIsSuccessful();
        self::assertJsonContains(['member' => [['name' => 'sort-a-host']]]);
        self::assertCount(1, (array) $response->toArray()['member']);
    }

    public function testItRejectsAnUnknownSortField(): void
    {
        $this->login();

        $this->request('GET', self::BASE_ENDPOINT, ['query' => ['sort' => ['poller' => 'asc']]]);
        self::assertResponseStatusCodeSame(400);
    }

    public function testItRejectsAnUnknownSortDirection(): void
    {
        $this->login();

        $this->request('GET', self::BASE_ENDPOINT, ['query' => ['sort' => ['name' => 'upward']]]);
        self::assertResponseStatusCodeSame(400);
    }

    public function testItRejectsAScalarSortParameter(): void
    {
        $this->login();

        $this->request('GET', self::BASE_ENDPOINT, ['query' => ['sort' => 'name']]);
        self::assertResponseStatusCodeSame(400);
    }

    /**
     * Names of the "sort-" prefixed hosts only, so that the hosts pre-seeded by the fixtures do not interfere.
     *
     * @param array<string, string> $sort
     *
     * @return list<string>
     */
    private function listSortedHostNames(array $sort): array
    {
        $response = $this->request('GET', self::BASE_ENDPOINT, ['query' => [
            'name' => ['lk' => 'sort-'],
            'sort' => $sort,
        ]]);
        self::assertResponseIsSuccessful();

        /** @var list<array{name: string}> $members */
        $members = $response->toArray()['member'];

        return array_column($members, 'name');
    }

    private function insertPoller(string $name): int
    {
        $this->connection->insert('nagios_server', [
            'name' => $name,
            'uid' => random_int(1, \PHP_INT_MAX),
        ]);

        return (int) $this->connection->lastInsertId();
    }

    private function insertHostTemplate(string $name, ?int $iconId = null): int
    {
        $this->connection->insert('host', [
            'host_name' => $name,
            'host_register' => '0',
        ]);
        $templateId = (int) $this->connection->lastInsertId();

        if ($iconId !== null) {
            $this->connection->insert('extended_host_information', [
                'host_host_id' => $templateId,
                'ehi_icon_image' => $iconId,
            ]);
        }

        return $templateId;
    }

    private function insertHost(
        string $name,
        int $pollerId,
        ?string $alias = null,
        bool $activated = true,
        ?int $iconId = null,
        string $address = '127.0.0.1',
    ): int {
        $this->connection->insert('host', [
            'host_name' => $name,
            'host_alias' => $alias,
            'host_address' => $address,
            'host_activate' => $activated ? '1' : '0',
            'host_register' => '1',
        ]);
        $hostId = (int) $this->connection->lastInsertId();

        $this->connection->insert('ns_host_relation', [
            'host_host_id' => $hostId,
            'nagios_server_id' => $pollerId,
        ]);

        // Every registered host always has a companion row here, even an empty one.
        $this->connection->insert('extended_host_information', [
            'host_host_id' => $hostId,
            'ehi_icon_image' => $iconId,
        ]);

        return $hostId;
    }

    private function insertImage(string $name): int
    {
        $this->connection->insert('view_img', ['img_name' => $name, 'img_path' => $name]);

        return (int) $this->connection->lastInsertId();
    }

    private function insertImageFolder(string $name): int
    {
        $this->connection->insert('view_img_dir', ['dir_name' => $name]);

        return (int) $this->connection->lastInsertId();
    }

    private function linkImageToFolder(int $imgId, int $dirId): void
    {
        $this->connection->insert('view_img_dir_relation', [
            'dir_dir_parent_id' => $dirId,
            'img_img_id' => $imgId,
        ]);
    }

    private function linkHostToTemplate(int $hostId, int $templateId): void
    {
        $this->connection->insert('host_template_relation', [
            'host_host_id' => $hostId,
            'host_tpl_id' => $templateId,
        ]);
    }

    private function insertHostGroup(string $name): int
    {
        $this->connection->insert('hostgroup', ['hg_name' => $name]);

        return (int) $this->connection->lastInsertId();
    }

    private function linkHostToGroup(int $hostId, int $groupId): void
    {
        $this->connection->insert('hostgroup_relation', [
            'host_host_id' => $hostId,
            'hostgroup_hg_id' => $groupId,
        ]);
    }

    private function createNonAdminContact(string $alias): int
    {
        $this->createApiUser($this->connection, $alias, admin: false);

        $contactId = $this->connection->fetchOne(
            'SELECT contact_id FROM contact WHERE contact_alias = :alias',
            ['alias' => $alias]
        );
        Assert::integer($contactId);

        return $contactId;
    }

    /**
     * Grants the "Configuration > Hosts > Hosts" (read-only) topology access, the legacy menu
     * role bridged to HostPermissionEnum::CanRead via
     * CredentialTransformer::LEGACY_PERMISSION_MAP (topology_page 60101, parented by 601 "Hosts"
     * and 6 "Configuration" — see topology fixtures in www/install/insertTopology.sql).
     *
     * @return int the Access Group id the contact was granted, reusable to scope centreon_acl rows
     */
    private function grantHostReadTopologyRole(int $contactId): int
    {
        $this->connection->insert('acl_groups', [
            'acl_group_name' => 'topology-group-' . $contactId,
            'acl_group_alias' => 'topology-group-' . $contactId,
            'acl_group_activate' => '1',
        ]);
        $aclGroupId = (int) $this->connection->lastInsertId();

        $this->connection->insert('acl_group_contacts_relations', [
            'acl_group_id' => $aclGroupId,
            'contact_contact_id' => $contactId,
        ]);

        $this->connection->insert('acl_topology', [
            'acl_topo_name' => 'topology-rule-' . $contactId,
            'acl_topo_alias' => 'topology-rule-' . $contactId,
            'acl_topo_activate' => '1',
        ]);
        $aclTopoId = (int) $this->connection->lastInsertId();

        $this->connection->insert('acl_group_topology_relations', [
            'acl_group_id' => $aclGroupId,
            'acl_topology_id' => $aclTopoId,
        ]);

        foreach ([6, 601, 60101] as $topologyPage) {
            $topologyId = $this->connection->fetchOne(
                'SELECT topology_id FROM topology WHERE topology_page = :page',
                ['page' => $topologyPage]
            );
            self::assertIsScalar($topologyId, "topology_page {$topologyPage} not found in fixtures");

            $this->connection->insert('acl_topology_relations', [
                'topology_topology_id' => (int) $topologyId,
                'acl_topo_id' => $aclTopoId,
                'access_right' => 2, // read-only
            ]);
        }

        return $aclGroupId;
    }

    private function addContactToCustomerAdminAclGroup(int $contactId): void
    {
        $this->connection->insert('acl_groups', [
            'acl_group_name' => 'customer_admin_acl',
            'acl_group_alias' => 'customer_admin_acl',
            'acl_group_activate' => '1',
        ]);
        $aclGroupId = (int) $this->connection->lastInsertId();

        $this->connection->insert('acl_group_contacts_relations', [
            'acl_group_id' => $aclGroupId,
            'contact_contact_id' => $contactId,
        ]);
    }

    /**
     * `Credential::hasUnrestrictedResourceAccess()` (customer_admin_acl → ROLE_CLOUD_ADMIN) is
     * resolved once, at hydration time, by `DbalCredentialRepository`'s own `$isCloudPlatform`
     * constructor argument (bound from the IS_CLOUD_PLATFORM env var). The platform is forced
     * here by replacing the container's `CredentialRepository` instance with one built with the
     * desired value, reusing its other real dependencies. Must run before the request is made.
     */
    private function forceCloudPlatform(): void
    {
        $this->forcePlatform(isCloudPlatform: true);
    }

    /**
     * Pins the on-premises platform explicitly rather than relying on the ambient
     * IS_CLOUD_PLATFORM default: an external test environment could set it to true, which would
     * silently turn this into a duplicate of testItIncludesAllHostsForCustomerAdminAclMemberOnCloudPlatform.
     */
    private function forceOnPremPlatform(): void
    {
        $this->forcePlatform(isCloudPlatform: false);
    }

    private function forcePlatform(bool $isCloudPlatform): void
    {
        $container = self::getContainer();

        /** @var Connection $connection */
        $connection = $container->get('doctrine.dbal.default_connection');
        /** @var TransformerInterface<RowTypeAlias, Credential> $transformer */
        $transformer = $container->get(CredentialTransformer::class);
        /** @var AccessGroupRepository $accessGroupRepository */
        $accessGroupRepository = $container->get(AccessGroupRepository::class);

        $container->set(
            CredentialRepository::class,
            new DbalCredentialRepository($connection, $transformer, $accessGroupRepository, $isCloudPlatform),
        );
    }
}
