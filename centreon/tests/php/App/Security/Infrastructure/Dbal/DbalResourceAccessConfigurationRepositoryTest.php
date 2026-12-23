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

use App\Security\Domain\Aggregate\ResourceAccess;
use App\Security\Domain\Aggregate\ResourceAccessId;
use App\Security\Domain\Aggregate\ResourceAccessName;
use App\Security\Domain\Aggregate\ResourceAccessTargets;
use App\Security\Domain\Aggregate\ResourceAccessTargetTypeEnum;
use App\Security\Domain\Exception\ResourceAccessNotFoundException;
use App\Security\Domain\Repository\Criteria\ResourceAccessCriteria;
use App\Security\Infrastructure\Dbal\DbalResourceAccessConfigurationRepository;
use App\Security\Infrastructure\Dbal\ResourceAccessTransformer;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class DbalResourceAccessConfigurationRepositoryTest extends KernelTestCase
{
    private Connection $connection;

    private DbalResourceAccessConfigurationRepository $repository;

    protected function setUp(): void
    {
        /** @var Connection $connection */
        $connection = self::getContainer()->get('doctrine.dbal.default_connection');
        $this->connection = $connection;

        $this->repository = new DbalResourceAccessConfigurationRepository($connection, new ResourceAccessTransformer());
    }

    public function testItReadsBackWhatItStored(): void
    {
        $resourceAccess = $this->add('stored');

        self::assertEquals($resourceAccess, $this->repository->getById($resourceAccess->id()));
    }

    public function testAnUpdateDoesNotUndoAConcurrentChange(): void
    {
        $resourceAccess = $this->add('renamed');
        $this->connection->update('acl_resources', ['acl_res_activate' => '0'], ['acl_res_id' => $resourceAccess->id()->value]);

        $this->repository->update($resourceAccess->with(name: new ResourceAccessName('new name')), $resourceAccess);

        $stored = $this->repository->getById($resourceAccess->id());
        self::assertSame(['new name', false], [$stored->name->value, $stored->isActivated]);
    }

    public function testANameIsUsedByAnotherOneOnly(): void
    {
        $resourceAccess = $this->add('unique');

        self::assertTrue($this->repository->isNameUsed(new ResourceAccessName('UNIQUE')));
        self::assertFalse($this->repository->isNameUsed(new ResourceAccessName('UNIQUE'), $resourceAccess->id()));
        self::assertFalse($this->repository->isNameUsed(new ResourceAccessName('unique 2')));
    }

    public function testAnUnknownOneIsNotFound(): void
    {
        $this->expectException(ResourceAccessNotFoundException::class);

        $this->repository->getById(new ResourceAccessId(999999));
    }

    public function testAnUpdateDoesNotUndoAConcurrentChangeOfWhatIsIncluded(): void
    {
        $resourceAccess = $this->add('opened');
        $this->connection->update('acl_resources', ['all_hosts' => '1', 'changed' => '0'], ['acl_res_id' => $resourceAccess->id()->value]);

        $this->repository->update($resourceAccess->with(description: 'new'), $resourceAccess);

        self::assertEquals(
            ['all_hosts' => '1', 'changed' => '1'],
            $this->connection->fetchAssociative('SELECT all_hosts, changed FROM acl_resources WHERE acl_res_id = ?', [$resourceAccess->id()->value]),
        );
    }

    public function testTheListLeavesTheIdsOfTheTargetsOut(): void
    {
        $this->connection->insert('host', ['host_name' => 'listed host', 'host_register' => '1']);
        $hostId = (int) $this->connection->lastInsertId();
        $resourceAccess = new ResourceAccess(null, new ResourceAccessName('listed only'), targets: new ResourceAccessTargets(['hosts' => [$hostId]], ['host_groups' => true]));
        $this->repository->add($resourceAccess);

        [$listed] = iterator_to_array($this->repository->findAll((new ResourceAccessCriteria())->withSearch('listed only')), false);

        self::assertSame([], $listed->targets->of(ResourceAccessTargetTypeEnum::Host));
        self::assertSame([ResourceAccessTargetTypeEnum::HostGroup], $listed->targets->wholeTypes());
        self::assertSame([$hostId], $this->repository->getById($resourceAccess->id())->targets->of(ResourceAccessTargetTypeEnum::Host));
    }

    private function add(string $name): ResourceAccess
    {
        $resourceAccess = new ResourceAccess(null, new ResourceAccessName($name), 'description', 'comment', true);
        $this->repository->add($resourceAccess);

        return $resourceAccess;
    }
}
