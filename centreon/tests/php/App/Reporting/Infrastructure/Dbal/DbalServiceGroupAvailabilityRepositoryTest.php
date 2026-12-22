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

use App\MonitoringConfiguration\Domain\Aggregate\ServiceGroup\ServiceGroupId;
use App\Reporting\Domain\Model\Availability\AvailabilityStatusEnum;
use App\Reporting\Domain\Model\Availability\ResourceTypeEnum;
use App\Reporting\Domain\Model\Availability\ServiceArchive;
use App\Reporting\Domain\Model\Period\ReportingDuration;
use App\Reporting\Domain\Repository\Criteria\AvailabilityMemberCriteria;
use App\Reporting\Infrastructure\Dbal\DbalServiceGroupAvailabilityRepository;
use App\Security\Domain\Aggregate\ActingUser;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class DbalServiceGroupAvailabilityRepositoryTest extends KernelTestCase
{
    use DbalRepositoryTestTrait;

    private DbalServiceGroupAvailabilityRepository $repository;

    protected function setUp(): void
    {
        $this->connect();
        $this->repository = new DbalServiceGroupAvailabilityRepository(
            $this->connection,
            $this->archiveSql(),
            $this->accessScopes(),
            $this->serviceArchiveTransformer(),
            $this->dailyArchiveTransformer(),
            $this->membersArchiveTransformer(),
        );
    }

    public function testARestrictedUserFindsTheGroupsTheirAclResourcesGrantOnly(): void
    {
        $granted = $this->insertServiceGroup('repo-granted', []);
        $other = $this->insertServiceGroup('repo-other', []);
        $disabled = $this->insertServiceGroup('repo-disabled', [], enabled: false);
        $user = $this->restrictedUser('repo-user');
        $this->grantGroups($this->insertAccessGroup($user->userId->value, 'repo-group'), [], [$granted, $disabled]);

        self::assertSame('repo-granted', $this->repository->findServiceGroup(new ServiceGroupId($granted), $user)?->name);
        self::assertNull($this->repository->findServiceGroup(new ServiceGroupId($other), $user));
        self::assertNull($this->repository->findServiceGroup(new ServiceGroupId($disabled), $user));
    }

    public function testTheMembersAreTheEnabledServicesOnEnabledHostsAsTheRealTimeDatabaseResolvesThem(): void
    {
        $host = $this->insertHost('repo-host');
        $disabledHost = $this->insertHost('repo-disabled-host', enabled: false);
        $ping = $this->insertService('repo-ping', $host);
        $disabled = $this->insertService('repo-disabled', $host, enabled: false);
        $elsewhere = $this->insertService('repo-elsewhere', $disabledHost);
        $serviceGroupId = $this->insertServiceGroup('repo-sg', [[$host, $ping], [$host, $disabled], [$disabledHost, $elsewhere]]);
        $this->archiveServiceDay($host, $ping, self::day('2026-11-02'), ['ok' => 100, 'unknown' => 5], ['unknown' => 1]);

        $members = iterator_to_array($this->repository->findMembers(new ServiceGroupId($serviceGroupId), $this->criteria(self::admin())), false);

        self::assertSame([['repo-host', 'repo-ping']], array_map(
            static fn (ServiceArchive $member): array => [$member->service->host->name, $member->service->name],
            $members,
        ));
        self::assertSame(105.0, $members[0]->archive->totalDuration());
        self::assertSame(1, $members[0]->archive->alerts(AvailabilityStatusEnum::Unknown));
    }

    public function testARestrictedUserListsThePairsTheAclCacheGrantsThemOnly(): void
    {
        $first = $this->insertHost('repo-a');
        $second = $this->insertHost('repo-b');
        $hostGroupId = $this->insertHostGroup('repo-hg', [$first, $second]);
        $memory = $this->insertHostGroupService('repo-memory', $hostGroupId);
        $serviceGroupId = $this->insertServiceGroup('repo-sg', [[$first, $memory], [$second, $memory]]);
        $user = $this->restrictedUser('repo-user');
        $this->grantService($this->insertAccessGroup($user->userId->value, 'repo-group'), $second, $memory);

        $members = iterator_to_array($this->repository->findMembers(new ServiceGroupId($serviceGroupId), $this->criteria($user)), false);

        self::assertSame(['repo-b'], array_map(static fn (ServiceArchive $member): string => $member->service->host->name, $members));
    }

    public function testEachDayAveragesTheMembersTheUserMaySee(): void
    {
        $monday = self::day('2026-11-02');
        $first = $this->insertHost('repo-a');
        $second = $this->insertHost('repo-b');
        $firstPing = $this->insertService('repo-ping', $first);
        $secondPing = $this->insertService('repo-ping', $second);
        $serviceGroupId = $this->insertServiceGroup('repo-sg', [[$first, $firstPing], [$second, $secondPing]]);
        $this->archiveServiceDay($first, $firstPing, $monday, ['ok' => 100]);
        $this->archiveServiceDay($second, $secondPing, $monday, ['ok' => 300, 'critical' => 40], ['critical' => 2]);
        // a pair of the group's ids that is not a member: host a, service of host b
        $this->archiveServiceDay($first, $secondPing, $monday, ['critical' => 10_000], ['critical' => 9]);
        $user = $this->restrictedUser('repo-user');
        $this->grantService($this->insertAccessGroup($user->userId->value, 'repo-group'), $second, $secondPing);

        $adminDays = $this->repository->findDailyArchives(new ServiceGroupId($serviceGroupId), self::admin(), self::window('2026-11-02', '2026-11-08'))->toArray();
        $userDays = $this->repository->findDailyArchives(new ServiceGroupId($serviceGroupId), $user, self::window('2026-11-02', '2026-11-08'))->toArray();

        self::assertSame(200.0, $adminDays[0]->archive->duration(AvailabilityStatusEnum::Ok));
        self::assertSame(20.0, $adminDays[0]->archive->duration(AvailabilityStatusEnum::Critical));
        self::assertSame(2, $adminDays[0]->archive->alerts(AvailabilityStatusEnum::Critical));
        self::assertSame(300.0, $userDays[0]->archive->duration(AvailabilityStatusEnum::Ok));
    }

    public function testTheAverageServiceIsTheAverageOfTheListedPairs(): void
    {
        $monday = self::day('2026-11-02');
        $first = $this->insertHost('repo-a');
        $second = $this->insertHost('repo-b');
        $shared = $this->insertHostGroupService('repo-memory', $this->insertHostGroup('repo-hg', [$first, $second]));
        $serviceGroupId = new ServiceGroupId($this->insertServiceGroup('repo-sg', [[$first, $shared], [$second, $shared]]));
        $this->archiveServiceDay($first, $shared, $monday, ['ok' => 80_000, 'warning' => 400, 'downtime' => 6_000], ['warning' => 3]);
        $this->archiveServiceDay($second, $shared, $monday, ['critical' => 86_400], ['critical' => 1]);
        $duration = new ReportingDuration(7 * self::DAY, 7 * self::DAY);

        $archive = $this->repository->getMembersArchive($serviceGroupId, self::admin(), self::window('2026-11-02', '2026-11-08'), $duration);

        self::assertAveragesTheMembers($this->repository->findMembers($serviceGroupId, $this->criteria(self::admin())), $archive, $duration);
        self::assertSame(43_200.0, $archive->average->duration(AvailabilityStatusEnum::Critical));
    }

    private function criteria(ActingUser $actor): AvailabilityMemberCriteria
    {
        return AvailabilityMemberCriteria::forActor(ResourceTypeEnum::Service, $actor, self::window('2026-11-02', '2026-11-08'));
    }
}
