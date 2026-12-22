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

use App\MonitoringConfiguration\Domain\Aggregate\Host\HostId;
use App\Reporting\Domain\Model\Availability\AvailabilityStatusEnum;
use App\Reporting\Domain\Model\Availability\DailyArchive;
use App\Reporting\Infrastructure\Dbal\DbalHostAvailabilityRepository;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class DbalHostAvailabilityRepositoryTest extends KernelTestCase
{
    use DbalRepositoryTestTrait;

    private DbalHostAvailabilityRepository $repository;

    protected function setUp(): void
    {
        $this->connect();
        $this->repository = new DbalHostAvailabilityRepository(
            $this->connection,
            $this->archiveSql(),
            $this->accessScopes(),
            $this->archiveTotalsTransformer(),
            $this->dailyArchiveTransformer(),
        );
    }

    public function testAnAdministratorFindsAnyHostButATemplate(): void
    {
        $hostId = $this->insertHost('repo-host', enabled: false);
        $templateId = $this->insertHost('repo-template', template: true);

        self::assertSame('repo-host', $this->repository->findHost(new HostId($hostId), self::admin())?->name);
        self::assertNull($this->repository->findHost(new HostId($templateId), self::admin()));
        self::assertNull($this->repository->findHost(new HostId(999_999), self::admin()));
    }

    public function testARestrictedUserFindsTheHostsTheAclCacheGrantsToOneOfTheirGroupsOnly(): void
    {
        $granted = $this->insertHost('repo-granted');
        $serviceOnly = $this->insertHost('repo-service-only');
        $other = $this->insertHost('repo-other');
        $user = $this->restrictedUser('repo-user');
        $accessGroupId = $this->insertAccessGroup($user->userId->value, 'repo-group');
        $this->grantHost($accessGroupId, $granted);
        // a service granted on a host does not grant the host
        $this->grantService($accessGroupId, $serviceOnly, $this->insertService('repo-svc', $serviceOnly));
        $this->grantHost($this->insertAccessGroup($this->insertContact('repo-someone-else'), 'repo-other-group'), $other);

        self::assertNotNull($this->repository->findHost(new HostId($granted), $user));
        self::assertNull($this->repository->findHost(new HostId($serviceOnly), $user));
        self::assertNull($this->repository->findHost(new HostId($other), $user));
    }

    public function testAUserWithoutAccessGroupFindsNoHost(): void
    {
        $hostId = $this->insertHost('repo-host');

        self::assertNull($this->repository->findHost(new HostId($hostId), $this->restrictedUser('repo-loner')));
    }

    public function testTheTotalsAddUpTheDaysOfTheWindow(): void
    {
        $hostId = $this->insertHost('repo-host');
        $monday = self::day('2026-11-02');
        $this->archiveHostDay($hostId, $monday, ['up' => 100, 'down' => 10, 'undetermined' => 5, 'downtime' => 7], ['up' => 1, 'down' => 2]);
        $this->archiveHostDay($hostId, $monday + self::DAY, ['up' => 200, 'unreachable' => 20], ['unreachable' => 3]);
        // before, after, and astride the end of the window
        $this->archiveHostDay($hostId, $monday - self::DAY, ['up' => 1_000]);
        $this->archiveHostDay($hostId, $monday + 2 * self::DAY, ['up' => 1_000]);
        $this->archiveHostDay($hostId, $monday + self::DAY + 43_200, ['up' => 1_000]);
        // another host
        $this->archiveHostDay($this->insertHost('repo-other'), $monday, ['up' => 1_000]);

        $totals = $this->repository->getArchiveTotals(new HostId($hostId), self::window('2026-11-02', '2026-11-03'));

        self::assertSame(300.0, $totals->duration(AvailabilityStatusEnum::Up));
        self::assertSame(10.0, $totals->duration(AvailabilityStatusEnum::Down));
        self::assertSame(20.0, $totals->duration(AvailabilityStatusEnum::Unreachable));
        self::assertSame(5.0, $totals->duration(AvailabilityStatusEnum::Undetermined));
        self::assertSame(7.0, $totals->duration(AvailabilityStatusEnum::Downtime));
        self::assertSame(1, $totals->alerts(AvailabilityStatusEnum::Up));
        self::assertSame(2, $totals->alerts(AvailabilityStatusEnum::Down));
        self::assertSame(3, $totals->alerts(AvailabilityStatusEnum::Unreachable));
    }

    /**
     * The cron archives the reporting hours of the days of the system, PHP counts the days of its own time zone.
     *
     * @return iterable<string, array{int, int}>
     */
    public static function provideCronOffsets(): iterable
    {
        yield 'a cron west of PHP, such as UTC for Paris' => [3_600, self::DAY];

        yield 'a cron east of PHP, such as Paris for UTC' => [-7_200, self::DAY];

        yield 'a cron far west of PHP' => [11 * 3_600, self::DAY];

        yield 'a cron far east of PHP' => [-11 * 3_600, self::DAY];

        yield 'reporting hours of the afternoon' => [14 * 3_600, 8 * 3_600];

        yield 'reporting hours of the morning' => [0, 6 * 3_600];
    }

    public function testReportingHoursThatEndBeforeTheyStartArchiveNothing(): void
    {
        $hostId = $this->insertHost('repo-host');
        $this->archiveHostDay($hostId, self::day('2026-11-02') + 22 * 3_600, ['up' => 10], [], -16 * 3_600);

        $window = self::window('2026-11-02', '2026-11-03');

        self::assertCount(0, $this->repository->findDailyArchives(new HostId($hostId), $window));
    }

    #[DataProvider('provideCronOffsets')]
    public function testADayArchivedInAnotherTimeZoneCountsForTheDayThatHoldsItsMiddle(int $offset, int $length): void
    {
        $hostId = $this->insertHost('repo-host');
        $monday = self::day('2026-11-02');
        foreach ([1, 10, 100, 1_000] as $index => $time) {
            // from Sunday to Wednesday
            $this->archiveHostDay($hostId, $monday + ($index - 1) * self::DAY + $offset, ['up' => $time], [], $length);
        }

        $window = self::window('2026-11-02', '2026-11-03');
        $days = $this->repository->findDailyArchives(new HostId($hostId), $window)->toArray();

        self::assertSame(110.0, $this->repository->getArchiveTotals(new HostId($hostId), $window)->duration(AvailabilityStatusEnum::Up));
        self::assertSame(
            ['2026-11-02', '2026-11-03'],
            array_map(static fn (DailyArchive $day): string => $day->dayIn(new \DateTimeZone('UTC'))->format('Y-m-d'), $days),
        );
    }

    public function testTheTotalsKeepTheReportingDaysOnly(): void
    {
        $hostId = $this->insertHost('repo-host');
        $monday = self::day('2026-11-02');
        for ($day = 0; $day < 7; $day++) {
            $this->archiveHostDay($hostId, $monday + $day * self::DAY, ['up' => 10 ** $day]);
        }

        // Tuesday, Wednesday and Sunday
        $totals = $this->repository->getArchiveTotals(new HostId($hostId), self::window('2026-11-02', '2026-11-08', [2, 3, 7]));

        self::assertSame(1_000_110.0, $totals->duration(AvailabilityStatusEnum::Up));
    }

    public function testAWindowWithoutReportingDayKeepsNothing(): void
    {
        $hostId = $this->insertHost('repo-host');
        $this->archiveHostDay($hostId, self::day('2026-11-02'), ['up' => 100]);

        $window = self::window('2026-11-02', '2026-11-02', [6, 7]);

        self::assertSame(0.0, $this->repository->getArchiveTotals(new HostId($hostId), $window)->totalDuration());
        self::assertCount(0, $this->repository->findDailyArchives(new HostId($hostId), $window));
    }

    public function testTheMissingColumnsOfTheArchiveSpendNoTime(): void
    {
        $hostId = $this->insertHost('repo-host');
        $this->connection->insert($this->realTime('log_archive_host'), [
            'host_id' => $hostId,
            'UPTimeScheduled' => 50,
            'date_start' => self::day('2026-11-02'),
            'date_end' => self::day('2026-11-03'),
        ]);

        $totals = $this->repository->getArchiveTotals(new HostId($hostId), self::window('2026-11-02', '2026-11-02'));

        self::assertSame(50.0, $totals->totalDuration());
        self::assertSame(0, $totals->alerts(AvailabilityStatusEnum::Down));
    }

    public function testTheDaysAreListedOldestFirst(): void
    {
        $hostId = $this->insertHost('repo-host');
        $monday = self::day('2026-11-02');
        $this->archiveHostDay($hostId, $monday + 2 * self::DAY, ['down' => 30], ['down' => 1]);
        $this->archiveHostDay($hostId, $monday, ['up' => 10]);

        $days = $this->repository->findDailyArchives(new HostId($hostId), self::window('2026-11-02', '2026-11-08'))->toArray();

        self::assertSame(
            [[$monday, $monday + self::DAY, 10.0], [$monday + 2 * self::DAY, $monday + 3 * self::DAY, 30.0]],
            array_map(static fn (DailyArchive $day): array => [$day->start, $day->end, $day->archive->totalDuration()], $days),
        );
        self::assertSame(1, $days[1]->archive->alerts(AvailabilityStatusEnum::Down));
    }
}
