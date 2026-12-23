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

use App\Security\Domain\Aggregate\MenuAccess;
use App\Security\Domain\Aggregate\MenuAccessId;
use App\Security\Domain\Aggregate\MenuAccessName;
use App\Security\Domain\Exception\MenuAccessNotFoundException;
use App\Security\Infrastructure\Dbal\DbalMenuAccessRepository;
use App\Security\Infrastructure\Dbal\MenuAccessTransformer;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class DbalMenuAccessRepositoryTest extends KernelTestCase
{
    private Connection $connection;

    private DbalMenuAccessRepository $repository;

    protected function setUp(): void
    {
        /** @var Connection $connection */
        $connection = self::getContainer()->get('doctrine.dbal.default_connection');
        $this->connection = $connection;

        $this->repository = new DbalMenuAccessRepository($connection, new MenuAccessTransformer());
    }

    public function testItReadsBackWhatItStored(): void
    {
        $menuAccess = $this->add('stored');

        self::assertEquals($menuAccess, $this->repository->getById($menuAccess->id()));
    }

    public function testAnUpdateDoesNotUndoAConcurrentChange(): void
    {
        $menuAccess = $this->add('renamed');
        $this->connection->update('acl_topology', ['acl_topo_activate' => '0'], ['acl_topo_id' => $menuAccess->id()->value]);

        $this->repository->update($menuAccess->with(name: new MenuAccessName('new name')), $menuAccess);

        $stored = $this->repository->getById($menuAccess->id());
        self::assertSame(['new name', false], [$stored->name->value, $stored->isActivated]);
    }

    public function testANameIsUsedByAnotherOneOnly(): void
    {
        $menuAccess = $this->add('unique');

        self::assertTrue($this->repository->isNameUsed(new MenuAccessName('UNIQUE')));
        self::assertFalse($this->repository->isNameUsed(new MenuAccessName('UNIQUE'), $menuAccess->id()));
        self::assertFalse($this->repository->isNameUsed(new MenuAccessName('unique 2')));
    }

    public function testAnUnknownOneIsNotFound(): void
    {
        $this->expectException(MenuAccessNotFoundException::class);

        $this->repository->getById(new MenuAccessId(999999));
    }

    private function add(string $name): MenuAccess
    {
        $menuAccess = new MenuAccess(null, new MenuAccessName($name), 'alias', 'comment', true);
        $this->repository->add($menuAccess);

        return $menuAccess;
    }
}
