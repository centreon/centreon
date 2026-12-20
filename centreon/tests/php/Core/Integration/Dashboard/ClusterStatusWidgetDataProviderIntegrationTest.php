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

namespace Tests\Core\Integration\Dashboard;

use App\Monitoring\Infrastructure\Legacy\ClusterStatusWidgetDataProvider;
use Centreon\Domain\Contact\Contact;
use Core\Application\Common\UseCase\ForbiddenResponse;
use Core\Dashboard\Domain\Model\DashboardPanel;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Tests\App\Monitoring\Infrastructure\InsertsRealTimeResources;
use Webmozart\Assert\Assert;

/**
 * The IT Edition module serves the cluster status widget of a public playlist page through the legacy container:
 * the provider must be built there, with the App services it reads through, and read with the ACL of the publisher.
 *
 * The fixtures are written in a transaction of the container's own connections, rolled back after each test.
 *
 * Run inside the Docker container:
 *   vendor/bin/phpunit -c phpunit.core-integration.xml --filter ClusterStatusWidgetDataProviderIntegrationTest
 */
final class ClusterStatusWidgetDataProviderIntegrationTest extends KernelTestCase
{
    use InsertsRealTimeResources;

    // Home > Dashboards > Viewer: the pages whose hierarchy builds ROLE_HOME_DASHBOARDS_VIEWER_RW
    private const DASHBOARD_VIEWER_TOPOLOGY_PAGES = [1, 104, 10401];

    // Mirrors DbalCredentialRepository::MENU_ACCESS_READ_WRITE
    private const MENU_ACCESS_READ_WRITE = 1;

    private ClusterStatusWidgetDataProvider $provider;

    private int $pollerId;

    protected function setUp(): void
    {
        $container = self::getContainer();
        /** @var Connection $connection */
        $connection = $container->get('doctrine.dbal.default_connection');
        $this->configurationConnection = $connection;
        /** @var Connection $realTimeConnection */
        $realTimeConnection = $container->get('doctrine.dbal.realtime_connection');
        $this->realTimeConnection = $realTimeConnection;
        $this->configurationConnection->beginTransaction();
        $this->realTimeConnection->beginTransaction();

        $provider = $container->get(ClusterStatusWidgetDataProvider::class);
        self::assertInstanceOf(ClusterStatusWidgetDataProvider::class, $provider);
        $this->provider = $provider;

        $this->pollerId = $this->insertPoller();
    }

    protected function tearDown(): void
    {
        $this->realTimeConnection->rollBack();
        $this->configurationConnection->rollBack();

        parent::tearDown();
    }

    public function testThePublisherReadsOnlyWhatItsAclGrants(): void
    {
        $visibleId = $this->insertHost('visible-host', $this->pollerId);
        $pingId = $this->insertService($visibleId, 'Ping');
        $this->insertService($visibleId, 'secret-service', status: 2);
        $hiddenId = $this->insertHost('secret-host', $this->pollerId, status: 1);
        $grantedGroupId = $this->insertHostGroup('Granted group', $visibleId, $hiddenId);
        $notGrantedGroupId = $this->insertHostGroup('secret-group', $visibleId);

        $alias = 'publisher-' . bin2hex(random_bytes(4));
        [$contactId, $accessGroupId] = $this->createDashboardViewer($alias, $grantedGroupId);
        $this->grantInAclCache($accessGroupId, $visibleId);
        $this->grantInAclCache($accessGroupId, $visibleId, $pingId);

        $data = $this->provider->getData(
            $this->panel([$grantedGroupId, $notGrantedGroupId]),
            (new Contact())->setId($contactId)->setAlias($alias)->setAdmin(false),
        );

        self::assertIsArray($data);
        /** @var list<array<string, mixed>> $member */
        $member = $data['member'];
        self::assertSame(['Granted group'], array_column($member, 'name'));
        self::assertSame(1, $member[0]['total_hosts']);
        self::assertSame(['critical' => 0, 'warning' => 0, 'unknown' => 0, 'pending' => 0, 'ok' => 1], $member[0]['host_counts']);
        /** @var list<array<string, mixed>> $hosts */
        $hosts = $member[0]['hosts'];
        self::assertSame(0, $member[0]['hosts_on_stopped_poller']);
        self::assertSame(
            [[
                'id' => $visibleId,
                'name' => 'visible-host',
                'status' => 'up',
                'is_acknowledged' => false,
                'is_in_downtime' => false,
                'services' => [
                    'total' => 1,
                    'ok' => 1,
                    'pending' => 0,
                    'warning' => ['unhandled' => 0, 'handled' => 0],
                    'critical' => ['unhandled' => 0, 'handled' => 0],
                    'unknown' => ['unhandled' => 0, 'handled' => 0],
                ],
                'problems' => [],
                'color' => 'ok',
                'is_host_down' => false,
                'affected_services' => 0,
                'is_poller_running' => true,
            ]],
            $hosts,
        );
        $body = (string) json_encode($data);
        foreach (['secret-host', 'secret-service', 'secret-group'] as $hiddenName) {
            self::assertStringNotContainsString($hiddenName, $body);
        }
    }

    public function testAPublisherWithoutTheDashboardsIsRefused(): void
    {
        $groupId = $this->insertHostGroup('Linux', $this->insertHost('web-01', $this->pollerId));
        $alias = 'publisher-' . bin2hex(random_bytes(4));
        $contactId = $this->insertContact($alias, admin: false);

        $data = $this->provider->getData($this->panel([$groupId]), (new Contact())->setId($contactId)->setAlias($alias)->setAdmin(false));

        self::assertInstanceOf(ForbiddenResponse::class, $data);
        self::assertSame('The publisher is not allowed to read the health of host groups', $data->getMessage());
    }

    public function testAnAdminPublisherReadsEverything(): void
    {
        $webId = $this->insertHost('web-01', $this->pollerId);
        $this->insertService($webId, 'Disk', status: 2);
        $groupId = $this->insertHostGroup('Linux', $webId);
        $alias = 'publisher-' . bin2hex(random_bytes(4));
        $contactId = $this->insertContact($alias, admin: true);

        $data = $this->provider->getData($this->panel([$groupId]), (new Contact())->setId($contactId)->setAlias($alias)->setAdmin(true));

        self::assertIsArray($data);
        /** @var list<array{name: string, hosts: list<array<string, mixed>>}> $member */
        $member = $data['member'];
        self::assertSame(['Linux'], array_column($member, 'name'));
        // no ACL cache row: an admin is not scoped
        self::assertSame(['web-01'], array_column($member[0]['hosts'], 'name'));
        self::assertSame('critical', $member[0]['hosts'][0]['color']);
    }

    /**
     * @param list<int> $hostGroupIds
     */
    private function panel(array $hostGroupIds): DashboardPanel
    {
        $resources = array_map(static fn (int $id): array => ['id' => $id, 'name' => "group {$id}"], $hostGroupIds);

        return new DashboardPanel(
            1,
            ClusterStatusWidgetDataProvider::WIDGET_NAME,
            ClusterStatusWidgetDataProvider::WIDGET_NAME,
            ['data' => ['resources' => [['resourceType' => 'host-group', 'resources' => $resources]]], 'options' => []],
            0,
            0,
            4,
            4,
            2,
            2,
        );
    }

    /**
     * A non-admin contact whose Access Group opens the dashboards to them as a viewer and grants them one host group.
     *
     * @return array{int, int} the ids of the contact and of its Access Group
     */
    private function createDashboardViewer(string $alias, int $hostGroupId): array
    {
        $connection = $this->configurationConnection;
        $contactId = $this->insertContact($alias, admin: false);

        $connection->insert('acl_groups', ['acl_group_name' => $alias, 'acl_group_alias' => $alias, 'acl_group_activate' => '1']);
        $accessGroupId = (int) $connection->lastInsertId();
        $connection->insert('acl_group_contacts_relations', ['acl_group_id' => $accessGroupId, 'contact_contact_id' => $contactId]);

        $connection->insert('acl_topology', ['acl_topo_name' => $alias, 'acl_topo_alias' => $alias, 'acl_topo_activate' => '1']);
        $aclTopologyId = (int) $connection->lastInsertId();
        $connection->insert('acl_group_topology_relations', ['acl_group_id' => $accessGroupId, 'acl_topology_id' => $aclTopologyId]);
        foreach (self::DASHBOARD_VIEWER_TOPOLOGY_PAGES as $page) {
            $topologyId = $connection->fetchOne('SELECT topology_id FROM topology WHERE topology_page = ?', [$page]);
            Assert::numeric($topologyId, "topology_page {$page} not found in fixtures");
            $connection->insert('acl_topology_relations', [
                'topology_topology_id' => (int) $topologyId,
                'acl_topo_id' => $aclTopologyId,
                'access_right' => self::MENU_ACCESS_READ_WRITE,
            ]);
        }

        $connection->insert('acl_resources', ['acl_res_name' => $alias, 'acl_res_alias' => $alias, 'acl_res_activate' => '1', 'all_hostgroups' => '0']);
        $aclResourceId = (int) $connection->lastInsertId();
        $connection->insert('acl_res_group_relations', ['acl_res_id' => $aclResourceId, 'acl_group_id' => $accessGroupId]);
        $connection->insert('acl_resources_hg_relations', ['acl_res_id' => $aclResourceId, 'hg_hg_id' => $hostGroupId]);

        return [$contactId, $accessGroupId];
    }

    private function insertContact(string $alias, bool $admin): int
    {
        $this->configurationConnection->insert('contact', [
            'contact_name' => $alias,
            'contact_alias' => $alias,
            'contact_admin' => $admin ? '1' : '0',
            'contact_register' => '1',
            'contact_activate' => '1',
            'contact_email' => "{$alias}@example.com",
        ]);

        return (int) $this->configurationConnection->lastInsertId();
    }
}
