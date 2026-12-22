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

use App\MonitoringConfiguration\Domain\Aggregate\HostGroup\HostGroupId;
use App\Reporting\Domain\Model\Availability\AvailabilityStatusEnum;
use App\Reporting\Domain\Model\Availability\HostArchive;
use App\Reporting\Domain\Model\Availability\ResourceTypeEnum;
use App\Reporting\Domain\Model\Period\ReportingDuration;
use App\Reporting\Domain\Repository\Criteria\AvailabilityMemberCriteria;
use App\Reporting\Infrastructure\Dbal\DbalHostGroupAvailabilityRepository;
use App\Security\Domain\Aggregate\ActingUser;
use App\Shared\Domain\Repository\Pagination;
use App\Shared\Domain\Repository\Paginator;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class DbalHostGroupAvailabilityRepositoryTest extends KernelTestCase
{
    use DbalRepositoryTestTrait;

    private DbalHostGroupAvailabilityRepository $repository;

    protected function setUp(): void
    {
        $this->connect();
        $this->repository = new DbalHostGroupAvailabilityRepository(
            $this->connection,
            $this->archiveSql(),
            $this->accessScopes(),
            $this->hostArchiveTransformer(),
            $this->dailyArchiveTransformer(),
            $this->membersArchiveTransformer(),
        );
    }

    public function testARestrictedUserFindsTheGroupsTheirAclResourcesGrantOnly(): void
    {
        $granted = $this->insertHostGroup('repo-granted', []);
        $other = $this->insertHostGroup('repo-other', []);
        $user = $this->restrictedUser('repo-user');
        $this->grantGroups($this->insertAccessGroup($user->userId->value, 'repo-group'), [$granted]);

        self::assertSame('repo-granted', $this->repository->findHostGroup(new HostGroupId($granted), $user)?->name);
        self::assertNull($this->repository->findHostGroup(new HostGroupId($other), $user));
        self::assertNotNull($this->repository->findHostGroup(new HostGroupId($other), self::admin()));
    }

    public function testTheMembersAreTheEnabledHostsOfTheGroupListedOnce(): void
    {
        $listedTwice = $this->insertHost('repo-b');
        $disabled = $this->insertHost('repo-c-disabled', enabled: false);
        $template = $this->insertHost('repo-d-template', template: true);
        $alone = $this->insertHost('repo-a');
        $hostGroupId = $this->insertHostGroup('repo-hg', [$listedTwice, $listedTwice, $disabled, $template, $alone]);
        $this->insertHostGroup('repo-other-hg', [$this->insertHost('repo-e-elsewhere')]);
        $this->archiveHostDay($listedTwice, self::day('2026-11-02'), ['up' => 100]);

        $members = $this->repository->findMembers(new HostGroupId($hostGroupId), $this->criteria(self::admin()));

        self::assertSame(['repo-a', 'repo-b'], $this->names($members));
        // the archive of the host listed twice is added up once
        self::assertSame(100.0, iterator_to_array($members, false)[1]->archive->duration(AvailabilityStatusEnum::Up));
    }

    public function testARestrictedUserListsTheHostsTheAclCacheGrantsThemOnly(): void
    {
        $granted = $this->insertHost('repo-granted');
        $hidden = $this->insertHost('repo-hidden');
        $hostGroupId = $this->insertHostGroup('repo-hg', [$granted, $hidden]);
        $user = $this->restrictedUser('repo-user');
        $accessGroupId = $this->insertAccessGroup($user->userId->value, 'repo-group');
        $this->grantGroups($accessGroupId, [$hostGroupId]);
        $this->grantHost($accessGroupId, $granted);

        $page = $this->repository->findMembers(new HostGroupId($hostGroupId), $this->criteria($user)->withPagination(new Pagination(1, 10)));

        self::assertInstanceOf(Paginator::class, $page);
        self::assertSame(1, $page->getTotalItems());
        self::assertSame(['repo-granted'], $this->names($page));
    }

    public function testTheMembersSortOnTheirTimeInAStatusThenOnTheirName(): void
    {
        $monday = self::day('2026-11-02');
        $mostlyDown = $this->insertHost('repo-z');
        $neverArchived = $this->insertHost('repo-y');
        $fullyUp = $this->insertHost('repo-x');
        $alsoFullyUp = $this->insertHost('repo-w');
        $hostGroupId = $this->insertHostGroup('repo-hg', [$mostlyDown, $neverArchived, $fullyUp, $alsoFullyUp]);
        $this->archiveHostDay($mostlyDown, $monday, ['up' => 400, 'down' => 86_000], ['down' => 3]);
        $this->archiveHostDay($fullyUp, $monday, ['up' => 86_400]);
        $this->archiveHostDay($alsoFullyUp, $monday, ['up' => 86_400], ['up' => 1]);

        $byUp = $this->names($this->repository->findMembers(new HostGroupId($hostGroupId), $this->criteria(self::admin())->withSort('up', 'DESC')));
        $byUndetermined = $this->names($this->repository->findMembers(new HostGroupId($hostGroupId), $this->criteria(self::admin())->withSort('undetermined', 'DESC')));
        $byAlerts = $this->names($this->repository->findMembers(new HostGroupId($hostGroupId), $this->criteria(self::admin())->withSort('total_alerts', 'DESC')));

        self::assertSame(['repo-w', 'repo-x', 'repo-z', 'repo-y'], $byUp);
        self::assertSame(['repo-y', 'repo-w', 'repo-x', 'repo-z'], $byUndetermined);
        self::assertSame(['repo-z', 'repo-w', 'repo-x', 'repo-y'], $byAlerts);
    }

    public function testTheMembersSortOnTheirAvailabilityThoseWithoutKnownTimeLast(): void
    {
        $monday = self::day('2026-11-02');
        // known for a short time only, but always up
        $available = $this->insertHost('repo-a');
        $degraded = $this->insertHost('repo-b');
        $unavailable = $this->insertHost('repo-c');
        $neverArchived = $this->insertHost('repo-d');
        $inDowntime = $this->insertHost('repo-e');
        $hostGroupId = new HostGroupId($this->insertHostGroup('repo-hg', [$available, $degraded, $unavailable, $neverArchived, $inDowntime]));
        $this->archiveHostDay($available, $monday, ['up' => 400, 'downtime' => 86_000]);
        $this->archiveHostDay($degraded, $monday, ['up' => 86_000, 'unreachable' => 400]);
        $this->archiveHostDay($unavailable, $monday, ['down' => 86_400]);
        $this->archiveHostDay($inDowntime, $monday, ['downtime' => 86_400]);

        $worstFirst = $this->names($this->repository->findMembers($hostGroupId, $this->criteria(self::admin())->withSort('availability', 'ASC')));
        $bestFirst = $this->names($this->repository->findMembers($hostGroupId, $this->criteria(self::admin())->withSort('availability', 'DESC')));

        self::assertSame(['repo-c', 'repo-b', 'repo-a', 'repo-d', 'repo-e'], $worstFirst);
        self::assertSame(['repo-a', 'repo-b', 'repo-c', 'repo-d', 'repo-e'], $bestFirst);
    }

    public function testTheMembersAreFilteredByNameLiterally(): void
    {
        $hostGroupId = $this->insertHostGroup('repo-hg', [$this->insertHost('repo_web'), $this->insertHost('repo-web')]);

        $members = $this->repository->findMembers(new HostGroupId($hostGroupId), $this->criteria(self::admin())->withName('o_w'));

        self::assertSame(['repo_web'], $this->names($members));
    }

    public function testEachDayAveragesTheMembersArchivedThatDayAndAddsUpTheirAlerts(): void
    {
        $monday = self::day('2026-11-02');
        $first = $this->insertHost('repo-a');
        $second = $this->insertHost('repo-b');
        $disabled = $this->insertHost('repo-c', enabled: false);
        $hostGroupId = $this->insertHostGroup('repo-hg', [$first, $second, $disabled]);
        $this->archiveHostDay($first, $monday, ['up' => 100, 'down' => 20], ['down' => 1]);
        $this->archiveHostDay($second, $monday, ['up' => 300], ['up' => 2]);
        $this->archiveHostDay($second, $monday + self::DAY, ['up' => 50]);
        $this->archiveHostDay($disabled, $monday, ['down' => 1_000], ['down' => 9]);

        $days = $this->repository->findDailyArchives(new HostGroupId($hostGroupId), self::admin(), self::window('2026-11-02', '2026-11-08'))->toArray();

        self::assertCount(2, $days);
        self::assertSame(200.0, $days[0]->archive->duration(AvailabilityStatusEnum::Up));
        self::assertSame(10.0, $days[0]->archive->duration(AvailabilityStatusEnum::Down));
        self::assertSame(1, $days[0]->archive->alerts(AvailabilityStatusEnum::Down));
        self::assertSame(2, $days[0]->archive->alerts(AvailabilityStatusEnum::Up));
        self::assertSame(50.0, $days[1]->archive->duration(AvailabilityStatusEnum::Up));
    }

    public function testARestrictedUsersDaysLeaveOutTheHostsTheyMayNotSee(): void
    {
        $monday = self::day('2026-11-02');
        $granted = $this->insertHost('repo-granted');
        $hidden = $this->insertHost('repo-hidden');
        $hostGroupId = $this->insertHostGroup('repo-hg', [$granted, $hidden]);
        $this->archiveHostDay($granted, $monday, ['up' => 100]);
        $this->archiveHostDay($hidden, $monday, ['down' => 100], ['down' => 7]);
        $user = $this->restrictedUser('repo-user');
        $this->grantHost($this->insertAccessGroup($user->userId->value, 'repo-group'), $granted);

        $days = $this->repository->findDailyArchives(new HostGroupId($hostGroupId), $user, self::window('2026-11-02', '2026-11-08'))->toArray();

        self::assertSame(100.0, $days[0]->archive->duration(AvailabilityStatusEnum::Up));
        self::assertSame(0, $days[0]->archive->alerts(AvailabilityStatusEnum::Down));
    }

    public function testTheAverageHostIsTheAverageOfTheListedHosts(): void
    {
        $monday = self::day('2026-11-02');
        $archivedTooLong = $this->insertHost('repo-a');
        $partlyArchived = $this->insertHost('repo-b');
        $neverArchived = $this->insertHost('repo-c');
        $disabled = $this->insertHost('repo-d', enabled: false);
        $hostGroupId = new HostGroupId($this->insertHostGroup('repo-hg', [$archivedTooLong, $partlyArchived, $partlyArchived, $neverArchived, $disabled]));
        // more than the week reported: this host misses no time, which must not make up for the others
        $this->archiveHostDay($archivedTooLong, $monday, ['up' => 700_000], ['up' => 1]);
        $this->archiveHostDay($partlyArchived, $monday, ['up' => 80_000, 'down' => 6_400], ['down' => 2]);
        $this->archiveHostDay($partlyArchived, $monday + self::DAY, ['unreachable' => 86_000, 'undetermined' => 400], ['unreachable' => 1]);
        $this->archiveHostDay($disabled, $monday, ['down' => 86_400], ['down' => 9]);
        $duration = new ReportingDuration(7 * self::DAY, 7 * self::DAY);

        $archive = $this->repository->getMembersArchive($hostGroupId, self::admin(), self::window('2026-11-02', '2026-11-08'), $duration);

        self::assertAveragesTheMembers($this->repository->findMembers($hostGroupId, $this->criteria(self::admin())), $archive, $duration);
        self::assertSame(3, $archive->count);
        self::assertSame(260_000.0, $archive->average->duration(AvailabilityStatusEnum::Up));
        self::assertEqualsWithDelta((604_800 - 172_400 + 604_800) / 3, $archive->average->duration(AvailabilityStatusEnum::Undetermined), 0.001);
        self::assertSame(2, $archive->average->alerts(AvailabilityStatusEnum::Down));
    }

    public function testARestrictedUsersAverageLeavesOutTheHostsTheyMayNotSee(): void
    {
        $monday = self::day('2026-11-02');
        $granted = $this->insertHost('repo-granted');
        $hidden = $this->insertHost('repo-hidden');
        $hostGroupId = new HostGroupId($this->insertHostGroup('repo-hg', [$granted, $hidden]));
        $this->archiveHostDay($granted, $monday, ['up' => 100]);
        $this->archiveHostDay($hidden, $monday, ['down' => 100], ['down' => 7]);
        $user = $this->restrictedUser('repo-user');
        $duration = new ReportingDuration(7 * self::DAY, 7 * self::DAY);

        $withoutAccess = $this->repository->getMembersArchive($hostGroupId, $user, self::window('2026-11-02', '2026-11-08'), $duration);
        $this->grantHost($this->insertAccessGroup($user->userId->value, 'repo-group'), $granted);
        $withAccess = $this->repository->getMembersArchive($hostGroupId, $user, self::window('2026-11-02', '2026-11-08'), $duration);

        self::assertSame(0, $withoutAccess->count);
        self::assertSame(1, $withAccess->count);
        self::assertSame(100.0, $withAccess->average->duration(AvailabilityStatusEnum::Up));
        self::assertSame(0, $withAccess->average->alerts(AvailabilityStatusEnum::Down));
    }

    public function testAnEmptyGroupOrAWindowWithoutReportingDayAveragesNothing(): void
    {
        $host = $this->insertHost('repo-a');
        $empty = new HostGroupId($this->insertHostGroup('repo-empty', []));
        $hostGroupId = new HostGroupId($this->insertHostGroup('repo-hg', [$host]));
        $this->archiveHostDay($host, self::day('2026-11-02'), ['up' => 100], ['up' => 1]);

        $emptyArchive = $this->repository->getMembersArchive($empty, self::admin(), self::window('2026-11-02', '2026-11-08'), new ReportingDuration(self::DAY, self::DAY));
        $noDayArchive = $this->repository->getMembersArchive($hostGroupId, self::admin(), self::window('2026-11-02', '2026-11-02', [7]), new ReportingDuration(0, self::DAY));

        self::assertSame(0, $emptyArchive->count);
        self::assertSame(0.0, $emptyArchive->average->totalDuration());
        self::assertSame(1, $noDayArchive->count);
        self::assertSame(0.0, $noDayArchive->average->totalDuration());
        self::assertSame(0, $noDayArchive->average->alerts(AvailabilityStatusEnum::Up));
    }

    private function criteria(ActingUser $actor): AvailabilityMemberCriteria
    {
        return AvailabilityMemberCriteria::forActor(ResourceTypeEnum::Host, $actor, self::window('2026-11-02', '2026-11-08'));
    }

    /**
     * @param iterable<HostArchive> $members
     *
     * @return list<string>
     */
    private function names(iterable $members): array
    {
        $names = [];
        foreach ($members as $member) {
            $names[] = $member->host->name;
        }

        return $names;
    }
}
