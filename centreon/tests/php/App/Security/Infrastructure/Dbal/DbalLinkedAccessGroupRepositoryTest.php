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

use App\Security\Domain\Aggregate\LinkedAccessGroup;
use App\Security\Infrastructure\Dbal\DbalLinkedAccessGroupRepository;
use App\Shared\Domain\Repository\Pagination;
use App\Shared\Infrastructure\InMemory\InMemoryPaginator;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class DbalLinkedAccessGroupRepositoryTest extends KernelTestCase
{
    private Connection $connection;

    private DbalLinkedAccessGroupRepository $repository;

    protected function setUp(): void
    {
        /** @var Connection $connection */
        $connection = self::getContainer()->get('doctrine.dbal.default_connection');
        $this->connection = $connection;

        $this->repository = new DbalLinkedAccessGroupRepository($connection);
    }

    public function testItFindsTheGroupsByIdButNoCloudRule(): void
    {
        [$group, $cloudRule] = [$this->insertGroup('group'), $this->insertGroup('rule', 1)];

        self::assertEquals([new LinkedAccessGroup($group, 'group')], $this->repository->findByIds([$cloudRule, $group, 999999])->toArray());
        self::assertCount(0, $this->repository->findByIds([]));
    }

    public function testItPaginatesTheChoicesByName(): void
    {
        [$second, $first] = [$this->insertGroup('linked_%_b'), $this->insertGroup('linked_%_a')];
        $this->insertGroup('linked other');

        $page = $this->repository->findChoices('linked_%', new Pagination(2, 1));

        self::assertInstanceOf(InMemoryPaginator::class, $page);
        self::assertSame(2, $page->getTotalItems());
        self::assertEquals([new LinkedAccessGroup($second, 'linked_%_b')], iterator_to_array($page, false));
        self::assertEquals([$first, $second], array_map(static fn (LinkedAccessGroup $group): int => $group->id, iterator_to_array($this->repository->findChoices('linked_%', null), false)));
    }

    private function insertGroup(string $name, int $cloudSpecific = 0): int
    {
        $this->connection->insert('acl_groups', ['acl_group_name' => $name, 'acl_group_alias' => 'alias', 'cloud_specific' => $cloudSpecific]);

        return (int) $this->connection->lastInsertId();
    }
}
