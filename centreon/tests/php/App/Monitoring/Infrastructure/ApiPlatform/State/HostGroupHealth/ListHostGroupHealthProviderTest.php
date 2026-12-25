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

namespace Tests\App\Monitoring\Infrastructure\ApiPlatform\State\HostGroupHealth;

use Doctrine\DBAL\Connection;
use Tests\App\Monitoring\Infrastructure\InsertsRealTimeResources;
use Tests\App\Shared\ApiTestCase;
use Webmozart\Assert\Assert;

final class ListHostGroupHealthProviderTest extends ApiTestCase
{
    use InsertsRealTimeResources;
    private const ENDPOINT = '/api/monitoring/host_groups/health';

    // Home > Dashboards > Viewer: the pages whose hierarchy builds ROLE_HOME_DASHBOARDS_VIEWER_RW
    private const DASHBOARD_VIEWER_TOPOLOGY_PAGES = [1, 104, 10401];

    // Mirrors DbalCredentialRepository::MENU_ACCESS_READ_WRITE
    private const ACL_ACCESS_READ_WRITE = 1;

    private Connection $connection;

    private int $pollerId;

    protected function setUp(): void
    {
        parent::setUp();

        /** @var Connection $connection */
        $connection = self::getContainer()->get('doctrine.dbal.default_connection');
        $this->connection = $connection;

        $this->configurationConnection = $connection;
        /** @var Connection $realTimeConnection */
        $realTimeConnection = self::getContainer()->get('doctrine.dbal.realtime_connection');
        $this->realTimeConnection = $realTimeConnection;

        $this->pollerId = $this->insertPoller();
    }

    public function testItRequiresAuthentication(): void
    {
        $this->request('GET', self::ENDPOINT, ['query' => ['host_group_id' => ['1']]]);

        self::assertResponseStatusCodeSame(401);
    }

    public function testItIsForbiddenWithoutADashboardRole(): void
    {
        $username = bin2hex(random_bytes(8));
        $this->createApiUser($this->connection, $username);
        $this->login($username);

        $this->request('GET', self::ENDPOINT, ['query' => ['host_group_id' => ['1']]]);

        self::assertResponseStatusCodeSame(403);
    }

    /**
     * @param array<string, mixed> $query
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('invalidQueries')]
    public function testItRejectsInvalidParameters(array $query): void
    {
        $this->login();

        $this->request('GET', self::ENDPOINT, ['query' => $query]);

        self::assertResponseStatusCodeSame(400);
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function invalidQueries(): iterable
    {
        yield 'no host group' => [[]];

        yield 'a host group id that is not a number' => [['host_group_id' => ['web']]];

        yield 'a host group id of zero' => [['host_group_id' => ['0']]];

        yield 'too many host groups' => [['host_group_id' => array_map('strval', range(1, 21))]];

        yield 'a host limit of zero' => [['host_group_id' => ['1'], 'host_limit' => '0']];

        yield 'a host limit above the maximum' => [['host_group_id' => ['1'], 'host_limit' => '501']];

        yield 'a host limit that is not an integer' => [['host_group_id' => ['1'], 'host_limit' => '1.5']];

        yield 'a host limit that is not a number' => [['host_group_id' => ['1'], 'host_limit' => 'abc']];

        yield 'an ignore_handled_problems that is not a boolean' => [['host_group_id' => ['1'], 'ignore_handled_problems' => 'maybe']];
    }

    /**
     * @param array<string, mixed> $query
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('validQueries')]
    public function testItAcceptsTheParametersAtTheirLimits(array $query): void
    {
        $this->login();

        $this->request('GET', self::ENDPOINT, ['query' => $query]);

        self::assertResponseIsSuccessful();
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function validQueries(): iterable
    {
        yield 'a single host group id, not as a list' => [['host_group_id' => '1']];

        yield 'exactly the maximum of host groups' => [['host_group_id' => array_map('strval', range(1, 20))]];

        yield 'the maximum host limit' => [['host_group_id' => ['1'], 'host_limit' => '500']];

        yield '21 values that are 20 host groups once repeated ones are read once' => [['host_group_id' => [...array_map('strval', range(1, 20)), '20']]];
    }

    public function testAnAdminReadsTheHealthOfTheRequestedGroups(): void
    {
        $webId = $this->insertHost('web-01', $this->pollerId);
        $this->insertService($webId, 'Ping');
        $this->insertService($webId, 'Disk', status: 2, acknowledged: true);
        $dbId = $this->insertHost('db-01', $this->pollerId, status: 1);
        $groupId = $this->insertHostGroup('Linux', $webId, $dbId);

        $this->login();
        $response = $this->request('GET', self::ENDPOINT, ['query' => ['host_group_id' => [(string) $groupId], 'host_limit' => '1']]);

        self::assertResponseIsSuccessful();
        /** @var list<array<string, mixed>> $member */
        $member = $response->toArray()['member'];
        self::assertCount(1, $member);
        self::assertSame($groupId, $member[0]['id']);
        self::assertSame('Linux', $member[0]['name']);
        self::assertSame(2, $member[0]['total_hosts']);
        self::assertSame(
            ['critical' => 2, 'warning' => 0, 'unknown' => 0, 'pending' => 0, 'ok' => 0],
            $this->withoutJsonLdKeys($member[0]['host_counts']),
        );
        /** @var list<array<string, mixed>> $hosts */
        $hosts = $member[0]['hosts'];
        self::assertCount(1, $hosts);
        self::assertSame($dbId, $hosts[0]['id']);
        self::assertSame('db-01', $hosts[0]['name']);
        self::assertSame('down', $hosts[0]['status']);
        self::assertFalse($hosts[0]['is_acknowledged']);
        self::assertFalse($hosts[0]['is_in_downtime']);
        self::assertSame('critical', $hosts[0]['color']);
        self::assertTrue($hosts[0]['is_host_down']);
        self::assertSame(0, $hosts[0]['affected_services']);
        self::assertTrue($hosts[0]['is_poller_running']);
        self::assertSame(0, $member[0]['hosts_on_stopped_poller']);
        self::assertSame(
            [
                'total' => 0,
                'ok' => 0,
                'pending' => 0,
                'warning' => ['unhandled' => 0, 'handled' => 0],
                'critical' => ['unhandled' => 0, 'handled' => 0],
                'unknown' => ['unhandled' => 0, 'handled' => 0],
            ],
            $this->withoutJsonLdKeys($hosts[0]['services']),
        );
        self::assertSame([], $hosts[0]['problems']);

        $response = $this->request('GET', self::ENDPOINT, ['query' => ['host_group_id' => [(string) $groupId]]]);
        /** @var list<array{hosts: list<array<string, mixed>>}> $member */
        $member = $response->toArray()['member'];
        $hosts = $member[0]['hosts'];
        self::assertSame('web-01', $hosts[1]['name']);
        self::assertSame('up', $hosts[1]['status']);
        self::assertSame(
            ['total' => 2, 'ok' => 1, 'pending' => 0, 'warning' => ['unhandled' => 0, 'handled' => 0], 'critical' => ['unhandled' => 0, 'handled' => 1], 'unknown' => ['unhandled' => 0, 'handled' => 0]],
            $this->withoutJsonLdKeys($hosts[1]['services']),
        );
        /** @var list<mixed> $problems */
        $problems = $hosts[1]['problems'];
        self::assertSame(
            [['name' => 'Disk', 'status' => 'critical', 'is_acknowledged' => true, 'is_in_downtime' => false]],
            array_map($this->withoutJsonLdKeys(...), $problems),
        );
    }

    /**
     * A restricted viewer reads only what their own ACL grants: nothing else is listed or counted.
     */
    public function testARestrictedViewerReadsOnlyWhatItsAclGrants(): void
    {
        $visibleId = $this->insertHost('visible-host', $this->pollerId);
        $pingId = $this->insertService($visibleId, 'Ping');
        $this->insertService($visibleId, 'secret-service', status: 2);
        $hiddenId = $this->insertHost('secret-host', $this->pollerId, status: 1);
        $grantedGroupId = $this->insertHostGroup('Granted group', $visibleId, $hiddenId);
        $notGrantedGroupId = $this->insertHostGroup('secret-group', $visibleId);

        $username = bin2hex(random_bytes(8));
        $accessGroupId = $this->createDashboardViewer($username, grantedHostGroupIds: [$grantedGroupId]);
        $this->grantInAclCache($accessGroupId, $visibleId);
        $this->grantInAclCache($accessGroupId, $visibleId, $pingId);
        $this->login($username);

        $response = $this->request('GET', self::ENDPOINT, [
            'query' => ['host_group_id' => [(string) $grantedGroupId, (string) $notGrantedGroupId]],
        ]);

        self::assertResponseIsSuccessful();
        /** @var list<array<string, mixed>> $member */
        $member = $response->toArray()['member'];
        self::assertSame(['Granted group'], array_column($member, 'name'));
        self::assertSame(1, $member[0]['total_hosts']);
        /** @var list<array<string, mixed>> $hosts */
        $hosts = $member[0]['hosts'];
        self::assertSame(['visible-host'], array_column($hosts, 'name'));
        $services = $this->withoutJsonLdKeys($hosts[0]['services']);
        self::assertSame(1, $services['total']);
        self::assertSame(['unhandled' => 0, 'handled' => 0], $services['critical']);
        self::assertSame([], $hosts[0]['problems']);

        self::assertNotContains($hiddenId, array_column($hosts, 'id'));
        $body = $response->getContent();
        foreach (['secret-host', 'secret-service', 'secret-group'] as $hiddenName) {
            self::assertStringNotContainsString($hiddenName, $body);
        }
    }

    public function testAnAdminChoosesWhetherHandledProblemsCount(): void
    {
        $webId = $this->insertHost('web-01', $this->pollerId);
        $this->insertService($webId, 'Disk', status: 2, acknowledged: true);
        $groupId = $this->insertHostGroup('Linux', $webId);
        $this->login();

        foreach (['false' => ['critical' => 1, 'ok' => 0], 'true' => ['critical' => 0, 'ok' => 1]] as $ignore => $expected) {
            $response = $this->request('GET', self::ENDPOINT, [
                'query' => ['host_group_id' => [(string) $groupId], 'ignore_handled_problems' => $ignore],
            ]);

            /** @var list<array{host_counts: array<string, mixed>, hosts: mixed}> $member */
            $member = $response->toArray()['member'];
            $counts = $this->withoutJsonLdKeys($member[0]['host_counts']);
            self::assertSame($expected, ['critical' => $counts['critical'], 'ok' => $counts['ok']], "ignore_handled_problems={$ignore}");
            /** @var list<array<string, mixed>> $hosts */
            $hosts = $member[0]['hosts'];
            self::assertSame(
                $ignore === 'false' ? ['critical', false, 1] : ['ok', false, 0],
                [$hosts[0]['color'], $hosts[0]['is_host_down'], $hosts[0]['affected_services']],
                "ignore_handled_problems={$ignore}",
            );
        }
    }

    public function testItTellsTheHostsOnAStoppedPoller(): void
    {
        $stoppedId = $this->insertHost('web-01', $this->insertPoller(running: false), status: 1);
        $groupId = $this->insertHostGroup('Linux', $stoppedId);
        $this->login();

        $response = $this->request('GET', self::ENDPOINT, ['query' => ['host_group_id' => [(string) $groupId]]]);

        self::assertResponseIsSuccessful();
        /** @var list<array{hosts_on_stopped_poller: int, hosts: list<array<string, mixed>>}> $member */
        $member = $response->toArray()['member'];
        self::assertSame(1, $member[0]['hosts_on_stopped_poller']);
        // it keeps its last colour
        self::assertSame(['critical', false], [$member[0]['hosts'][0]['color'], $member[0]['hosts'][0]['is_poller_running']]);
    }

    public function testARepeatedHostGroupIsReadOnce(): void
    {
        $groupId = (string) $this->insertHostGroup('Empty');
        $this->login();

        $response = $this->request('GET', self::ENDPOINT, ['query' => ['host_group_id' => [$groupId, $groupId]]]);

        self::assertResponseIsSuccessful();
        /** @var list<array<string, mixed>> $member */
        $member = $response->toArray()['member'];
        self::assertSame(['Empty'], array_column($member, 'name'));
    }

    public function testAHostGroupWithoutHostIsReadWithNone(): void
    {
        $emptyId = $this->insertHostGroup('Empty');
        $this->login();

        $response = $this->request('GET', self::ENDPOINT, ['query' => ['host_group_id' => [(string) $emptyId]]]);

        self::assertResponseIsSuccessful();
        /** @var list<array<string, mixed>> $member */
        $member = $response->toArray()['member'];
        self::assertSame(['Empty'], array_column($member, 'name'));
        self::assertSame(0, $member[0]['total_hosts']);
        self::assertSame([], $member[0]['hosts']);
    }

    /**
     * An ACL resource granting "all host groups" grants the host groups, not their hosts: those still come from the
     * ACL cache.
     */
    public function testARestrictedViewerGrantedAllHostGroupsReadsAnyOfThemWithTheHostsItMaySee(): void
    {
        $visibleId = $this->insertHost('visible-host', $this->pollerId);
        $hiddenId = $this->insertHost('secret-host', $this->pollerId, status: 1);
        $linuxId = $this->insertHostGroup('Linux', $visibleId, $hiddenId);
        $emptyId = $this->insertHostGroup('Empty');

        $username = bin2hex(random_bytes(8));
        $accessGroupId = $this->createDashboardViewer($username, grantedHostGroupIds: [], allHostGroups: true);
        $this->grantInAclCache($accessGroupId, $visibleId);
        $this->login($username);

        $response = $this->request('GET', self::ENDPOINT, [
            'query' => ['host_group_id' => [(string) $linuxId, (string) $emptyId]],
        ]);

        self::assertResponseIsSuccessful();
        /** @var list<array{name: string, total_hosts: int, hosts: list<array<string, mixed>>}> $member */
        $member = $response->toArray()['member'];
        self::assertSame(['Empty', 'Linux'], array_column($member, 'name'));
        self::assertSame(1, $member[1]['total_hosts']);
        self::assertSame(['visible-host'], array_column($member[1]['hosts'], 'name'));
        self::assertStringNotContainsString('secret-host', $response->getContent());
    }

    public function testARestrictedViewerAskingOnlyForAGroupNotGrantedReadsNothing(): void
    {
        $webId = $this->insertHost('web-01', $this->pollerId);
        $grantedGroupId = $this->insertHostGroup('Granted group', $webId);
        $notGrantedGroupId = $this->insertHostGroup('secret-group', $webId);

        $username = bin2hex(random_bytes(8));
        $accessGroupId = $this->createDashboardViewer($username, grantedHostGroupIds: [$grantedGroupId]);
        $this->grantInAclCache($accessGroupId, $webId);
        $this->login($username);

        $response = $this->request('GET', self::ENDPOINT, ['query' => ['host_group_id' => [(string) $notGrantedGroupId]]]);

        self::assertResponseIsSuccessful();
        self::assertSame([], $response->toArray()['member']);
        self::assertStringNotContainsString('secret-group', $response->getContent());
    }

    /**
     * A non-admin contact whose Access Group opens the dashboards to them as a viewer and grants them these host
     * groups only, or every host group.
     *
     * @param list<int> $grantedHostGroupIds
     *
     * @return int the id of the contact's Access Group
     */
    private function createDashboardViewer(string $username, array $grantedHostGroupIds, bool $allHostGroups = false): int
    {
        $this->createApiUser($this->connection, $username);
        $contactId = $this->connection->fetchOne('SELECT contact_id FROM contact WHERE contact_alias = ?', [$username]);
        Assert::numeric($contactId);

        $this->connection->insert('acl_groups', [
            'acl_group_name' => "viewers-{$username}",
            'acl_group_alias' => "viewers-{$username}",
            'acl_group_activate' => '1',
        ]);
        $accessGroupId = (int) $this->connection->lastInsertId();
        $this->connection->insert('acl_group_contacts_relations', ['acl_group_id' => $accessGroupId, 'contact_contact_id' => (int) $contactId]);

        $this->connection->insert('acl_topology', [
            'acl_topo_name' => "dashboards-{$username}",
            'acl_topo_alias' => "dashboards-{$username}",
            'acl_topo_activate' => '1',
        ]);
        $aclTopologyId = (int) $this->connection->lastInsertId();
        $this->connection->insert('acl_group_topology_relations', ['acl_group_id' => $accessGroupId, 'acl_topology_id' => $aclTopologyId]);
        foreach (self::DASHBOARD_VIEWER_TOPOLOGY_PAGES as $page) {
            $topologyId = $this->connection->fetchOne('SELECT topology_id FROM topology WHERE topology_page = ?', [$page]);
            Assert::numeric($topologyId, "topology_page {$page} not found in fixtures");
            $this->connection->insert('acl_topology_relations', [
                'topology_topology_id' => (int) $topologyId,
                'acl_topo_id' => $aclTopologyId,
                'access_right' => self::ACL_ACCESS_READ_WRITE,
            ]);
        }

        $this->connection->insert('acl_resources', [
            'acl_res_name' => "resources-{$username}",
            'acl_res_alias' => "resources-{$username}",
            'acl_res_activate' => '1',
            'all_hostgroups' => $allHostGroups ? '1' : '0',
        ]);
        $aclResourceId = (int) $this->connection->lastInsertId();
        $this->connection->insert('acl_res_group_relations', ['acl_res_id' => $aclResourceId, 'acl_group_id' => $accessGroupId]);
        foreach ($grantedHostGroupIds as $hostGroupId) {
            $this->connection->insert('acl_resources_hg_relations', ['acl_res_id' => $aclResourceId, 'hg_hg_id' => $hostGroupId]);
        }

        return $accessGroupId;
    }

    /**
     * The object without its JSON-LD keys, those starting with an at sign, nested objects included but not those inside
     * lists.
     *
     * @return array<string, mixed>
     */
    private function withoutJsonLdKeys(mixed $object): array
    {
        Assert::isArray($object);

        $values = [];
        foreach ($object as $key => $value) {
            if (! str_starts_with((string) $key, '@')) {
                $values[(string) $key] = is_array($value) && ! array_is_list($value) ? $this->withoutJsonLdKeys($value) : $value;
            }
        }

        return $values;
    }
}
