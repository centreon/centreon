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

namespace Tests\App\MonitoringConfiguration\Infrastructure\Dbal;

use App\MonitoringConfiguration\Domain\Aggregate\HostServicePair;
use App\MonitoringConfiguration\Domain\Aggregate\ServiceGroup\ServiceGroup;
use App\MonitoringConfiguration\Domain\Aggregate\ServiceGroup\ServiceGroupId;
use App\MonitoringConfiguration\Domain\Aggregate\ServiceGroup\ServiceGroupName;
use App\MonitoringConfiguration\Domain\Aggregate\ServiceGroup\ServiceTemplatePair;
use App\MonitoringConfiguration\Domain\Repository\Criteria\ServiceGroupCriteria;
use App\MonitoringConfiguration\Infrastructure\Dbal\DbalServiceGroupRepository;
use App\MonitoringConfiguration\Infrastructure\Dbal\ServiceGroupTransformer;
use App\Security\Domain\Aggregate\AccessScope;
use App\Security\Domain\Service\AccessScopeResolver;
use App\Shared\Domain\Collection;
use App\Shared\Domain\Repository\Pagination;
use App\Shared\Domain\Repository\Paginator;
use App\Shared\Domain\Repository\SortDirectionEnum;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Uid\Uuid;
use Tests\App\Security\Infrastructure\Double\FakeResourceAccessRepository;
use Tests\App\Security\Infrastructure\Double\TestActingUsers;

final class DbalServiceGroupRepositoryTest extends KernelTestCase
{
    private Connection $connection;

    private FakeResourceAccessRepository $resourceAccessRepository;

    private DbalServiceGroupRepository $repository;

    private string $tag;

    protected function setUp(): void
    {
        /** @var Connection $connection */
        $connection = self::getContainer()->get('doctrine.dbal.default_connection');
        $this->connection = $connection;

        // the ACL tiers are pinned by DbalResourceAccessRepositoryTest: a fake supplies the access scope here
        $this->resourceAccessRepository = new FakeResourceAccessRepository();
        $this->repository = new DbalServiceGroupRepository(
            $this->connection,
            new ServiceGroupTransformer(),
            new AccessScopeResolver($this->resourceAccessRepository),
        );

        // unique per test run so assertions are isolated from any pre-seeded service group
        $this->tag = Uuid::v4()->toRfc4122();
    }

    public function testItIncludesDisabledGroups(): void
    {
        $this->insertServiceGroup("enabled-{$this->tag}");
        $this->insertServiceGroup("disabled-{$this->tag}", activate: '0');

        $names = $this->names($this->repository->findAll(ServiceGroupCriteria::unscoped()->withName($this->tag)));

        self::assertSame(["enabled-{$this->tag}", "disabled-{$this->tag}"], $names);
    }

    public function testItSkipsRowsWithoutAName(): void
    {
        $validId = $this->insertServiceGroup("sg-{$this->tag}");
        $nullNameId = $this->insertServiceGroup(null);
        $emptyNameId = $this->insertServiceGroup('');
        // compares equal to '' under the PAD SPACE collation
        $blankNameId = $this->insertServiceGroup('   ');

        // no name filter: a LIKE filter would exclude NULL names by itself and hide a missing guard
        $ids = $this->ids($this->repository->findAll(ServiceGroupCriteria::unscoped()));

        self::assertContains($validId, $ids);
        self::assertNotContains($nullNameId, $ids, 'A service group with a NULL name is skipped.');
        self::assertNotContains($emptyNameId, $ids, 'A service group with an empty name is skipped.');
        self::assertNotContains($blankNameId, $ids, 'A service group with a blank name is skipped.');
    }

    public function testItOrdersById(): void
    {
        // inserted in reverse alphabetical order: an order by name would list them the other way round
        $this->insertServiceGroup("b-{$this->tag}");
        $this->insertServiceGroup("a-{$this->tag}");

        $names = $this->names($this->repository->findAll(ServiceGroupCriteria::unscoped()->withName($this->tag)));

        self::assertSame(["b-{$this->tag}", "a-{$this->tag}"], $names);
    }

    public function testItFiltersByNameLike(): void
    {
        $this->insertServiceGroup("prefix-match-{$this->tag}-suffix");
        $this->insertServiceGroup("other-{$this->tag}");

        $names = $this->names($this->repository->findAll(ServiceGroupCriteria::unscoped()->withName("match-{$this->tag}")));

        self::assertSame(["prefix-match-{$this->tag}-suffix"], $names);
    }

    public function testItPaginatesAndCountsAcrossPages(): void
    {
        $this->insertServiceGroup("pg-{$this->tag}-A");
        $this->insertServiceGroup("pg-{$this->tag}-B");
        $this->insertServiceGroup("pg-{$this->tag}-C");

        // page 2 @ 1 item/page proves the OFFSET arithmetic (a page-1 request cannot)
        $result = $this->repository->findAll(
            ServiceGroupCriteria::unscoped()->withName("pg-{$this->tag}-")->withPagination(new Pagination(2, 1))
        );

        self::assertInstanceOf(Paginator::class, $result);
        self::assertSame(3, $result->getTotalItems());
        self::assertSame(["pg-{$this->tag}-B"], $this->names($result));
    }

    public function testAnUnrestrictedScopeIsNotScoped(): void
    {
        $this->insertServiceGroup("a-{$this->tag}");
        $this->insertServiceGroup("b-{$this->tag}");
        $this->resourceAccessRepository->serviceGroupScope = AccessScope::unrestricted(ServiceGroupId::class);

        $names = $this->names($this->repository->findAll(
            ServiceGroupCriteria::forActor(TestActingUsers::restricted(42))->withName($this->tag)
        ));

        self::assertSame(["a-{$this->tag}", "b-{$this->tag}"], $names);
    }

    public function testItRestrictsToTheAllowedIds(): void
    {
        $this->insertServiceGroup("other-{$this->tag}");
        $grantedId = $this->insertServiceGroup("granted-{$this->tag}");
        $this->resourceAccessRepository->serviceGroupScope = AccessScope::restrictedTo(
            ServiceGroupId::class,
            [new ServiceGroupId($grantedId)],
        );

        $names = $this->names($this->repository->findAll(
            ServiceGroupCriteria::forActor(TestActingUsers::restricted(42))->withName($this->tag)
        ));

        self::assertSame(["granted-{$this->tag}"], $names);
    }

    public function testAScopeAllowingNothingReturnsAnEmptyEnvelope(): void
    {
        $this->insertServiceGroup("sg-{$this->tag}");
        $this->resourceAccessRepository->serviceGroupScope = AccessScope::restrictedTo(ServiceGroupId::class, []);

        $result = $this->repository->findAll(
            ServiceGroupCriteria::forActor(TestActingUsers::restricted(42))->withName($this->tag)->withPagination(new Pagination(1, 10))
        );

        self::assertInstanceOf(Paginator::class, $result);
        self::assertSame(0, $result->getTotalItems());
        self::assertSame([], $this->names($result));
    }

    public function testFindNamesByIdsReturnsTheNamesIndexedByIdDisabledGroupsIncluded(): void
    {
        $enabledId = $this->insertServiceGroup("names-{$this->tag}");
        $disabledId = $this->insertServiceGroup("disabled-{$this->tag}", activate: '0');

        $names = $this->findNamesByIds($enabledId, $disabledId);

        // Indexed by id, in no particular order: the query has no ORDER BY.
        self::assertCount(2, $names);
        self::assertSame("names-{$this->tag}", $names[$enabledId]);
        self::assertSame("disabled-{$this->tag}", $names[$disabledId]);
    }

    public function testFindNamesByIdsLeavesOutAnUnknownOrNamelessGroup(): void
    {
        $namelessId = $this->insertServiceGroup(null);
        $emptyNameId = $this->insertServiceGroup('');

        self::assertSame([], $this->findNamesByIds($namelessId, $emptyNameId, $namelessId + 1000000));
    }

    public function testFindNamesByIdsIgnoresTheActorsScope(): void
    {
        // Names are looked up by id: scoping what a service shows is the caller's.
        $this->resourceAccessRepository->serviceGroupScope = AccessScope::restrictedTo(ServiceGroupId::class, []);
        $groupId = $this->insertServiceGroup("scoped-{$this->tag}");

        self::assertSame([$groupId => "scoped-{$this->tag}"], $this->findNamesByIds($groupId));
    }

    public function testFindNamesByIdsWithoutIdsIsEmpty(): void
    {
        self::assertCount(0, $this->repository->findNamesByIds(new Collection([], ServiceGroupId::class)));
    }

    public function testItReadsTheOwnColumnsAndLeavesTheRelationsEmpty(): void
    {
        $id = $this->insertServiceGroup("cols-{$this->tag}", activate: '0', alias: 'Web services', comment: 'Front web', geoCoords: '48.85,2.35');
        $this->linkService($id, $this->insertHost("h-{$this->tag}"), $this->insertService('HTTP'));

        $serviceGroups = iterator_to_array($this->repository->findAll(ServiceGroupCriteria::unscoped()->withName($this->tag)));

        self::assertCount(1, $serviceGroups);
        $serviceGroup = $serviceGroups[0];
        self::assertSame(
            [$id, "cols-{$this->tag}", 'Web services', 'Front web', '48.85,2.35', false],
            [
                $serviceGroup->id()->value,
                $serviceGroup->name->value,
                $serviceGroup->alias?->value,
                $serviceGroup->comment?->value,
                (string) $serviceGroup->geoCoordinates,
                $serviceGroup->isActivated,
            ],
        );
        self::assertCount(0, $serviceGroup->services);
    }

    public function testItFiltersByAliasLike(): void
    {
        $this->insertServiceGroup("a-{$this->tag}", alias: 'Web services');
        $this->insertServiceGroup("b-{$this->tag}", alias: 'Databases');

        $names = $this->names($this->repository->findAll(ServiceGroupCriteria::unscoped()->withName($this->tag)->withAlias('web')));

        self::assertSame(["a-{$this->tag}"], $names);
    }

    public function testTheSearchMatchesTheNameOrTheAlias(): void
    {
        $this->insertServiceGroup("web-{$this->tag}", alias: 'Front');
        $this->insertServiceGroup("front-{$this->tag}", alias: 'Web services');
        $this->insertServiceGroup("db-{$this->tag}", alias: 'Databases');

        $names = $this->names($this->repository->findAll(
            ServiceGroupCriteria::unscoped()->withName($this->tag)->withNameOrAlias('web')
        ));

        self::assertSame(["web-{$this->tag}", "front-{$this->tag}"], $names);
    }

    public function testItFiltersByStatus(): void
    {
        $this->insertServiceGroup("on-{$this->tag}");
        $this->insertServiceGroup("off-{$this->tag}", activate: '0');

        $criteria = ServiceGroupCriteria::unscoped()->withName($this->tag);

        self::assertSame(["on-{$this->tag}"], $this->names($this->repository->findAll($criteria->withActivated(true))));
        self::assertSame(["off-{$this->tag}"], $this->names($this->repository->findAll($criteria->withActivated(false))));
    }

    public function testTheLikeFiltersTakeWildcardsLiterally(): void
    {
        $this->insertServiceGroup("{$this->tag}-500", alias: 'a_b');
        $this->insertServiceGroup("{$this->tag}-50%", alias: 'axb');

        $criteria = ServiceGroupCriteria::unscoped()->withName($this->tag);

        self::assertSame(["{$this->tag}-50%"], $this->names($this->repository->findAll($criteria->withNameOrAlias('50%'))));
        self::assertSame(["{$this->tag}-500"], $this->names($this->repository->findAll($criteria->withAlias('a_b'))));

        $this->insertServiceGroup("{$this->tag}-backslash", alias: 'c\\d');
        $this->insertServiceGroup("{$this->tag}-plain", alias: 'cd');
        self::assertSame(["{$this->tag}-backslash"], $this->names($this->repository->findAll($criteria->withAlias('c\\d'))));
        self::assertSame(["{$this->tag}-50%"], $this->names($this->repository->findAll(ServiceGroupCriteria::unscoped()->withName("{$this->tag}-50%"))));
    }

    public function testItSortsOnTheRequestedColumnThenById(): void
    {
        $this->insertServiceGroup("b-{$this->tag}");
        $this->insertServiceGroup("c-{$this->tag}", activate: '0');
        $this->insertServiceGroup("a-{$this->tag}");

        $criteria = ServiceGroupCriteria::unscoped()->withName($this->tag);

        self::assertSame(
            ["c-{$this->tag}", "b-{$this->tag}", "a-{$this->tag}"],
            $this->names($this->repository->findAll($criteria->withSort('name', SortDirectionEnum::DESC))),
        );
        // the status ties are broken by id
        self::assertSame(
            ["b-{$this->tag}", "a-{$this->tag}", "c-{$this->tag}"],
            $this->names($this->repository->findAll($criteria->withSort('activated', SortDirectionEnum::DESC))),
        );
    }

    public function testFindOneReadsTheGroupWithItsServicesAndServiceTemplates(): void
    {
        $id = $this->insertServiceGroup("one-{$this->tag}", activate: '0', alias: 'Web services');
        $hostId = $this->insertHost("h-{$this->tag}");
        $otherHostId = $this->insertHost("h2-{$this->tag}");
        $serviceId = $this->insertService('HTTP');
        $hostTemplateId = $this->insertHost("ht-{$this->tag}", register: '0');
        $serviceTemplateId = $this->insertService('generic', register: '0');
        $this->linkService($id, $otherHostId, $serviceId);
        $this->linkService($id, $hostId, $serviceId);
        // a duplicated link row reads once
        $this->linkService($id, $hostId, $serviceId);
        $this->linkService($id, $hostTemplateId, $serviceTemplateId);

        $serviceGroup = $this->repository->findOne(new ServiceGroupId($id), TestActingUsers::restricted(42));

        self::assertNotNull($serviceGroup);
        self::assertSame(["one-{$this->tag}", 'Web services', false], [$serviceGroup->name->value, $serviceGroup->alias?->value, $serviceGroup->isActivated]);
        self::assertSame([[$hostId, $serviceId], [$otherHostId, $serviceId]], $this->servicePairs($serviceGroup));
        self::assertSame([[$hostTemplateId, $serviceTemplateId]], $this->templatePairs($serviceGroup));
    }

    public function testFindOneLeavesOutTheOtherRows(): void
    {
        $id = $this->insertServiceGroup("other-{$this->tag}");
        $hostId = $this->insertHost("h-{$this->tag}");
        $hostTemplateId = $this->insertHost("ht-{$this->tag}", register: '0');
        $serviceId = $this->insertService('HTTP');
        $serviceTemplateId = $this->insertService('generic', register: '0');
        $metaServiceId = $this->insertService('meta', register: '2');
        $this->connection->insert('hostgroup', ['hg_name' => "hg-{$this->tag}"]);
        $hostGroupId = (int) $this->connection->lastInsertId();

        // a host group link, a meta service, and mixed host / template rows
        $this->connection->insert('servicegroup_relation', ['servicegroup_sg_id' => $id, 'hostgroup_hg_id' => $hostGroupId, 'service_service_id' => $serviceId]);
        $this->connection->insert('servicegroup_relation', [
            'servicegroup_sg_id' => $id,
            'hostgroup_hg_id' => $hostGroupId,
            'host_host_id' => $hostId,
            'service_service_id' => $serviceId,
        ]);
        $this->linkService($id, $hostId, $metaServiceId);
        $this->linkService($id, $hostId, $serviceTemplateId);
        $this->linkService($id, $hostTemplateId, $serviceId);

        $serviceGroup = $this->repository->findOne(new ServiceGroupId($id), TestActingUsers::unrestricted());

        self::assertNotNull($serviceGroup);
        self::assertSame([], $this->servicePairs($serviceGroup));
        self::assertSame([], $this->templatePairs($serviceGroup));
    }

    public function testFindOneIsNullForAnUnknownOrNamelessGroup(): void
    {
        $namelessId = $this->insertServiceGroup(null);

        self::assertNull($this->repository->findOne(new ServiceGroupId($namelessId), TestActingUsers::unrestricted()));
        self::assertNull($this->repository->findOne(new ServiceGroupId($namelessId + 1000000), TestActingUsers::unrestricted()));
    }

    public function testFindOneIsNullOutsideTheActorsScope(): void
    {
        $grantedId = $this->insertServiceGroup("granted-{$this->tag}");
        $otherId = $this->insertServiceGroup("other-{$this->tag}");
        $this->resourceAccessRepository->serviceGroupScope = AccessScope::restrictedTo(ServiceGroupId::class, [new ServiceGroupId($grantedId)]);

        self::assertNotNull($this->repository->findOne(new ServiceGroupId($grantedId), TestActingUsers::restricted(42)));
        self::assertNull($this->repository->findOne(new ServiceGroupId($otherId), TestActingUsers::restricted(42)));
        self::assertNotNull($this->repository->findOne(new ServiceGroupId($otherId), TestActingUsers::unrestricted()));
    }

    /**
     * @return list<array{int, int}>
     */
    private function servicePairs(ServiceGroup $serviceGroup): array
    {
        return array_values(array_map(
            static fn (HostServicePair $pair): array => [$pair->hostId->value, $pair->serviceId->value],
            $serviceGroup->services->toArray(),
        ));
    }

    /**
     * @return list<array{int, int}>
     */
    private function templatePairs(ServiceGroup $serviceGroup): array
    {
        return array_values(array_map(
            static fn (ServiceTemplatePair $pair): array => [$pair->hostTemplateId->value, $pair->serviceTemplateId->value],
            $serviceGroup->serviceTemplates->toArray(),
        ));
    }

    private function insertHost(string $name, string $register = '1'): int
    {
        $this->connection->insert('host', ['host_name' => $name, 'host_register' => $register]);

        return (int) $this->connection->lastInsertId();
    }

    private function insertService(string $description, string $register = '1'): int
    {
        $this->connection->insert('service', ['service_description' => $description, 'service_register' => $register]);

        return (int) $this->connection->lastInsertId();
    }

    private function linkService(int $serviceGroupId, int $hostId, int $serviceId): void
    {
        $this->connection->insert('servicegroup_relation', [
            'servicegroup_sg_id' => $serviceGroupId,
            'host_host_id' => $hostId,
            'service_service_id' => $serviceId,
        ]);
    }

    /**
     * @param \IteratorAggregate<int, ServiceGroup>&\Countable $result
     *
     * @return list<string>
     */
    private function names(\IteratorAggregate&\Countable $result): array
    {
        return array_values(array_map(
            static fn (ServiceGroup $serviceGroup): string => $serviceGroup->name->value,
            iterator_to_array($result)
        ));
    }

    /**
     * @param \IteratorAggregate<int, ServiceGroup>&\Countable $result
     *
     * @return list<int>
     */
    private function ids(\IteratorAggregate&\Countable $result): array
    {
        return array_values(array_map(
            static fn (ServiceGroup $serviceGroup): int => $serviceGroup->id()->value,
            iterator_to_array($result)
        ));
    }

    private function insertServiceGroup(
        ?string $name,
        string $activate = '1',
        ?string $alias = null,
        ?string $comment = null,
        ?string $geoCoords = null,
    ): int {
        $this->connection->insert('servicegroup', [
            'sg_name' => $name,
            'sg_activate' => $activate,
            'sg_alias' => $alias,
            'sg_comment' => $comment,
            'geo_coords' => $geoCoords,
        ]);

        return (int) $this->connection->lastInsertId();
    }

    /**
     * @return array<string> indexed by id
     */
    private function findNamesByIds(int ...$ids): array
    {
        $names = $this->repository->findNamesByIds(new Collection(
            array_map(static fn (int $id): ServiceGroupId => new ServiceGroupId($id), $ids),
            ServiceGroupId::class,
        ));

        return array_map(static fn (ServiceGroupName $name): string => $name->value, $names->toArray());
    }
}
