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

use App\Security\Domain\Aggregate\ResourceAccessTarget;
use App\Security\Domain\Aggregate\ResourceAccessTargetTypeEnum;
use App\Security\Infrastructure\Dbal\DbalResourceAccessTargetRepository;
use App\Shared\Domain\Repository\Pagination;
use App\Shared\Infrastructure\InMemory\InMemoryPaginator;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class DbalResourceAccessTargetRepositoryTest extends KernelTestCase
{
    private Connection $connection;

    private DbalResourceAccessTargetRepository $repository;

    protected function setUp(): void
    {
        /** @var Connection $connection */
        $connection = self::getContainer()->get('doctrine.dbal.default_connection');
        $this->connection = $connection;

        $this->repository = new DbalResourceAccessTargetRepository($connection);
    }

    public function testItFindsTheHostsByIdButNoTemplate(): void
    {
        [$host, $template] = [$this->insertHost('host'), $this->insertHost('template', '0')];

        $found = $this->repository->findByIds(ResourceAccessTargetTypeEnum::Host, [$template, $host, 999999]);

        self::assertEquals([new ResourceAccessTarget($host, 'host')], $found->toArray());
        self::assertCount(0, $this->repository->findByIds(ResourceAccessTargetTypeEnum::Host, []));
    }

    public function testItPaginatesTheChoicesByName(): void
    {
        [$second] = [$this->insertHost('target_%_b'), $this->insertHost('target_%_a'), $this->insertHost('target other')];

        $page = $this->repository->findChoices(ResourceAccessTargetTypeEnum::Host, 'target_%', new Pagination(2, 1));

        self::assertInstanceOf(InMemoryPaginator::class, $page);
        self::assertSame(2, $page->getTotalItems());
        self::assertEquals([new ResourceAccessTarget($second, 'target_%_b')], iterator_to_array($page, false));
    }

    private function insertHost(string $name, string $register = '1'): int
    {
        $this->connection->insert('host', ['host_name' => $name, 'host_register' => $register]);

        return (int) $this->connection->lastInsertId();
    }
}
