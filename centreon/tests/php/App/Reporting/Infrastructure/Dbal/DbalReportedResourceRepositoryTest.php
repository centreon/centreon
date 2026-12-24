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

namespace Tests\App\Reporting\Infrastructure\Dbal;

use App\Reporting\Domain\Model\Resource\ReportedHost;
use App\Reporting\Domain\Model\Resource\ReportedHostGroup;
use App\Reporting\Domain\Model\Resource\ReportedServiceGroup;
use App\Reporting\Domain\Repository\Criteria\ReportedResourceCriteria;
use App\Reporting\Infrastructure\Dbal\DbalReportedResourceRepository;
use App\Shared\Domain\Repository\Pagination;
use App\Shared\Domain\Repository\Paginator;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class DbalReportedResourceRepositoryTest extends KernelTestCase
{
    use DbalRepositoryTestTrait;

    private DbalReportedResourceRepository $repository;

    protected function setUp(): void
    {
        $this->connect();
        $this->repository = new DbalReportedResourceRepository($this->connection, $this->archiveSql(), $this->accessScopes());
    }

    public function testTheHostsAreTheEnabledOnesByName(): void
    {
        $this->insertHost('repo-b');
        $this->insertHost('repo-a');
        $this->insertHost('repo-c-disabled', enabled: false);
        $this->insertHost('repo-d-template', template: true);

        $hosts = $this->repository->findHosts(ReportedResourceCriteria::forActor(self::admin())->withName('repo-'));

        self::assertSame(['repo-a', 'repo-b'], array_map(static fn (ReportedHost $host): string => $host->name, iterator_to_array($hosts, false)));
    }

    public function testARestrictedUserPicksTheHostsTheAclCacheGrantsThem(): void
    {
        $granted = $this->insertHost('repo-granted');
        $this->insertHost('repo-hidden');
        $user = $this->restrictedUser('repo-user');
        $this->grantHost($this->insertAccessGroup($user->userId->value, 'repo-group'), $granted);

        $page = $this->repository->findHosts(ReportedResourceCriteria::forActor($user)->withPagination(new Pagination(1, 5)));

        self::assertInstanceOf(Paginator::class, $page);
        self::assertSame(1, $page->getTotalItems());
        self::assertSame(['repo-granted'], array_map(static fn (ReportedHost $host): string => $host->name, iterator_to_array($page, false)));
    }

    public function testAResourceGrantingAllHostGroupsGrantsTheEnabledOnes(): void
    {
        $this->insertHostGroup('repo-hg-a', []);
        $this->insertHostGroup('repo-hg-disabled', [], enabled: false);
        $user = $this->restrictedUser('repo-user');
        $accessGroupId = $this->insertAccessGroup($user->userId->value, 'repo-group');
        $this->grantGroups($accessGroupId);
        $this->connection->executeStatement(
            "UPDATE acl_resources SET all_hostgroups = '1' WHERE acl_res_id = (SELECT acl_res_id FROM acl_res_group_relations WHERE acl_group_id = ?)",
            [$accessGroupId],
        );

        $hostGroups = $this->repository->findHostGroups(ReportedResourceCriteria::forActor($user)->withName('repo-hg'));

        self::assertSame(['repo-hg-a'], array_map(static fn (ReportedHostGroup $group): string => $group->name, iterator_to_array($hostGroups, false)));
    }

    public function testARestrictedUserWithoutGroupPicksNone(): void
    {
        $this->insertServiceGroup('repo-sg', []);

        $page = $this->repository->findServiceGroups(ReportedResourceCriteria::forActor($this->restrictedUser('repo-user'))->withPagination(new Pagination(1, 5)));

        self::assertInstanceOf(Paginator::class, $page);
        self::assertSame(0, $page->getTotalItems());
    }

    public function testTheServiceGroupsTheUserMaySeeArePicked(): void
    {
        $granted = $this->insertServiceGroup('repo-sg-granted', []);
        $this->insertServiceGroup('repo-sg-hidden', []);
        $user = $this->restrictedUser('repo-user');
        $this->grantGroups($this->insertAccessGroup($user->userId->value, 'repo-group'), [], [$granted]);

        $serviceGroups = $this->repository->findServiceGroups(ReportedResourceCriteria::forActor($user));

        self::assertSame(['repo-sg-granted'], array_map(
            static fn (ReportedServiceGroup $group): string => $group->name,
            iterator_to_array($serviceGroups, false),
        ));
    }
}
