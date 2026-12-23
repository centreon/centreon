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

use App\Security\Domain\Aggregate\ActionAccess;
use App\Security\Domain\Aggregate\ActionAccessId;
use App\Security\Domain\Aggregate\ActionAccessName;
use App\Security\Domain\Exception\ActionAccessNotFoundException;
use App\Security\Infrastructure\Dbal\ActionAccessTransformer;
use App\Security\Infrastructure\Dbal\DbalActionAccessRepository;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class DbalActionAccessRepositoryTest extends KernelTestCase
{
    private Connection $connection;

    private DbalActionAccessRepository $repository;

    protected function setUp(): void
    {
        /** @var Connection $connection */
        $connection = self::getContainer()->get('doctrine.dbal.default_connection');
        $this->connection = $connection;

        $this->repository = new DbalActionAccessRepository($connection, new ActionAccessTransformer());
    }

    public function testItReadsBackWhatItStored(): void
    {
        $actionAccess = $this->add('stored');

        self::assertEquals($actionAccess, $this->repository->getById($actionAccess->id()));
    }

    public function testAnUpdateDoesNotUndoAConcurrentChange(): void
    {
        $actionAccess = $this->add('renamed');
        $this->connection->update('acl_actions', ['acl_action_activate' => '0'], ['acl_action_id' => $actionAccess->id()->value]);

        $this->repository->update($actionAccess->with(name: new ActionAccessName('new name')), $actionAccess);

        $stored = $this->repository->getById($actionAccess->id());
        self::assertSame(['new name', false], [$stored->name->value, $stored->isActivated]);
    }

    public function testANameIsUsedByAnotherOneOnly(): void
    {
        $actionAccess = $this->add('unique');

        self::assertTrue($this->repository->isNameUsed(new ActionAccessName('UNIQUE')));
        self::assertFalse($this->repository->isNameUsed(new ActionAccessName('UNIQUE'), $actionAccess->id()));
        self::assertFalse($this->repository->isNameUsed(new ActionAccessName('unique 2')));
    }

    public function testAnUnknownOneIsNotFound(): void
    {
        $this->expectException(ActionAccessNotFoundException::class);

        $this->repository->getById(new ActionAccessId(999999));
    }

    private function add(string $name): ActionAccess
    {
        $actionAccess = new ActionAccess(null, new ActionAccessName($name), 'description', true);
        $this->repository->add($actionAccess);

        return $actionAccess;
    }
}
