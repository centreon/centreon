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

namespace Tests\App\Security\Infrastructure\ApiPlatform\State\AccessGroup;

use Doctrine\DBAL\Connection;
use Symfony\Component\Uid\Uuid;
use Tests\App\Shared\ApiTestCase;
use Webmozart\Assert\Assert;

abstract class AccessGroupApiTestCase extends ApiTestCase
{
    protected const URI = '/api/administration/access_groups';
    protected const JSON = ['accept' => 'application/json'];
    protected const PATCH = ['accept' => 'application/json', 'content-type' => 'application/merge-patch+json'];

    // topology pages whose hierarchy builds ROLE_ADMINISTRATION_ACL_ACCESS_GROUPS_R[W] (www/install/insertTopology.sql)
    /** @var list<int> */
    protected const TOPOLOGY_PAGES = [5, 502, 50203];
    protected const ACL_ACCESS_READ_WRITE = 1;
    protected const ACL_ACCESS_READ_ONLY = 2;

    protected Connection $connection;

    protected string $tag;

    protected function setUp(): void
    {
        parent::setUp();
        /** @var Connection $connection */
        $connection = self::getContainer()->get('doctrine.dbal.default_connection');
        $this->connection = $connection;

        $this->tag = Uuid::v4()->toRfc4122();
    }

    final protected function loginAsPageUser(?int $accessRight): void
    {
        $contactId = $this->insertContact('page-user');
        $groupId = $this->insertGroup('page-group');
        $this->link('acl_group_contacts_relations', 'contact_contact_id', $contactId, $groupId);

        if ($accessRight !== null) {
            $menuId = $this->insert('acl_topology', ['acl_topo_name' => 'page', 'acl_topo_activate' => '1']);
            $this->link('acl_group_topology_relations', 'acl_topology_id', $menuId, $groupId);
            foreach (static::TOPOLOGY_PAGES as $page) {
                $topologyId = $this->connection->fetchOne('SELECT topology_id FROM topology WHERE topology_page = ?', [$page]);
                Assert::integerish($topologyId);
                $this->connection->insert('acl_topology_relations', ['topology_topology_id' => (int) $topologyId, 'acl_topo_id' => $menuId, 'access_right' => $accessRight]);
            }
        }

        $this->login("page-user-{$this->tag}");
    }

    final protected function insertContact(string $name, bool $admin = false, int $register = 1): int
    {
        return $this->insert('contact', [
            'contact_name' => "{$name}-{$this->tag}",
            'contact_alias' => "{$name}-{$this->tag}",
            'contact_admin' => $admin ? '1' : '0',
            'contact_register' => $register,
            'contact_activate' => '1',
        ]);
    }

    /**
     * @param array<string, int|string> $columns
     */
    final protected function insertGroup(string $name, array $columns = []): int
    {
        return $this->insert('acl_groups', ['acl_group_name' => "{$name}-{$this->tag}", 'acl_group_alias' => 'alias', 'acl_group_activate' => '1', ...$columns]);
    }

    final protected function link(string $table, string $column, int $targetId, int $groupId): void
    {
        $this->connection->insert($table, [$column => $targetId, 'acl_group_id' => $groupId]);
    }

    /**
     * @param array<string, int|string> $columns
     */
    final protected function insert(string $table, array $columns): int
    {
        $this->connection->insert($table, $columns);

        return (int) $this->connection->lastInsertId();
    }

    /**
     * @param array<string, int|string> $criteria
     */
    final protected function countRows(string $table, array $criteria): int
    {
        $qb = $this->connection->createQueryBuilder()->select('COUNT(*)')->from($table);
        foreach ($criteria as $column => $value) {
            $qb->andWhere($qb->expr()->eq($column, $qb->createNamedParameter($value)));
        }
        $total = $table === 'log_action' ? $this->countLogs($criteria) : $qb->executeQuery()->fetchOne();
        Assert::integerish($total);

        return (int) $total;
    }

    /**
     * @param array<string, int|string> $criteria
     */
    private function countLogs(array $criteria): int
    {
        /** @var Connection $realtime */
        $realtime = self::getContainer()->get('doctrine.dbal.realtime_connection');
        $total = $realtime->fetchOne(
            'SELECT COUNT(*) FROM log_action WHERE object_type = ? AND object_id = ? AND action_type = ?',
            [$criteria['object_type'], $criteria['object_id'], $criteria['action_type']],
        );
        Assert::integerish($total);

        return (int) $total;
    }
}
