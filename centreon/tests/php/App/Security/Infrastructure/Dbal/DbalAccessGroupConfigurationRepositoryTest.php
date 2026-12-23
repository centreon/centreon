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

namespace Tests\App\Security\Infrastructure\Dbal;

use App\Security\Domain\Aggregate\AccessGroup;
use App\Security\Domain\Aggregate\AccessGroupId;
use App\Security\Domain\Aggregate\AccessGroupLinks;
use App\Security\Domain\Aggregate\AccessGroupLinkTypeEnum;
use App\Security\Domain\Aggregate\AccessGroupName;
use App\Security\Domain\Exception\AccessGroupNotFoundException;
use App\Security\Infrastructure\Dbal\AccessGroupTransformer;
use App\Security\Infrastructure\Dbal\DbalAccessGroupConfigurationRepository;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class DbalAccessGroupConfigurationRepositoryTest extends KernelTestCase
{
    private Connection $connection;

    private DbalAccessGroupConfigurationRepository $repository;

    protected function setUp(): void
    {
        /** @var Connection $connection */
        $connection = self::getContainer()->get('doctrine.dbal.default_connection');
        $this->connection = $connection;

        $this->repository = new DbalAccessGroupConfigurationRepository($connection, new AccessGroupTransformer());
    }

    public function testItReadsBackWhatItStored(): void
    {
        $actionIds = [$this->insertAction('first'), $this->insertAction('second')];
        $group = $this->add('stored group', new AccessGroupLinks(['action_access' => $actionIds]));

        self::assertEquals($group, $this->repository->getById($group->id()));
    }

    public function testItWritesOnlyTheLinksThatChanged(): void
    {
        [$kept, $removed, $added] = [$this->insertAction('kept'), $this->insertAction('removed'), $this->insertAction('added')];
        $group = $this->add('changed group', new AccessGroupLinks(['action_access' => [$kept, $removed]]));

        $this->repository->update($group->with(links: ['action_access' => [$kept, $added]]), $group);

        $stored = $this->connection->fetchFirstColumn('SELECT acl_action_id FROM acl_group_actions_relations WHERE acl_group_id = ? ORDER BY acl_action_id', [$group->id()->value]);
        self::assertEquals([$kept, $added], $stored);
    }

    public function testAnUpdateDoesNotUndoAConcurrentChange(): void
    {
        $group = $this->add('renamed group');
        $this->connection->update('acl_groups', ['acl_group_activate' => '0'], ['acl_group_id' => $group->id()->value]);

        $this->repository->update($group->with(name: new AccessGroupName('new name')), $group);

        $stored = $this->repository->getById($group->id());
        self::assertSame(['new name', false], [$stored->name->value, $stored->isActivated]);
    }

    public function testANameIsUsedByAnotherGroupOnly(): void
    {
        $group = $this->add('unique group');

        self::assertTrue($this->repository->isNameUsed(new AccessGroupName('UNIQUE GROUP')));
        self::assertFalse($this->repository->isNameUsed(new AccessGroupName('UNIQUE GROUP'), $group->id()));
        self::assertFalse($this->repository->isNameUsed(new AccessGroupName('unique group 2')));
    }

    public function testALinkLeftBehindByADeletedEntityIsNotRead(): void
    {
        $actionId = $this->insertAction('gone');
        $group = $this->add('group', new AccessGroupLinks(['action_access' => [$actionId]]));

        // no foreign key removes this link
        $this->connection->delete('acl_actions', ['acl_action_id' => $actionId]);

        self::assertSame([], $this->repository->getById($group->id())->links->of(AccessGroupLinkTypeEnum::ActionAccess));
    }

    public function testAnUnknownGroupIsNotFound(): void
    {
        $this->expectException(AccessGroupNotFoundException::class);

        $this->repository->getById(new AccessGroupId(999999));
    }

    private function add(string $name, AccessGroupLinks $links = new AccessGroupLinks()): AccessGroup
    {
        $group = new AccessGroup(null, new AccessGroupName($name), 'alias', true, $links);
        $this->repository->add($group);

        return $group;
    }

    private function insertAction(string $name): int
    {
        $this->connection->insert('acl_actions', ['acl_action_name' => $name]);

        return (int) $this->connection->lastInsertId();
    }
}
