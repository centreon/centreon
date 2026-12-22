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
use App\MonitoringConfiguration\Domain\Aggregate\Service\ServiceId;
use App\Reporting\Domain\Model\Availability\AvailabilityStatusEnum;
use App\Reporting\Domain\Model\Availability\ResourceTypeEnum;
use App\Reporting\Domain\Model\Availability\ServiceArchive;
use App\Reporting\Domain\Model\Period\ReportingDuration;
use App\Reporting\Domain\Repository\Criteria\AvailabilityMemberCriteria;
use App\Reporting\Infrastructure\Dbal\DbalServiceAvailabilityRepository;
use App\Shared\Domain\Repository\Pagination;
use App\Shared\Domain\Repository\Paginator;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class DbalServiceAvailabilityRepositoryTest extends KernelTestCase
{
    use DbalRepositoryTestTrait;

    private DbalServiceAvailabilityRepository $repository;

    protected function setUp(): void
    {
        $this->connect();
        $this->repository = new DbalServiceAvailabilityRepository(
            $this->connection,
            $this->archiveSql(),
            $this->accessScopes(),
            $this->archiveTotalsTransformer(),
            $this->dailyArchiveTransformer(),
            $this->serviceArchiveTransformer(),
            $this->membersArchiveTransformer(),
        );
    }

    public function testAServiceIsFoundOnItsHostOnly(): void
    {
        $hostId = $this->insertHost('repo-host');
        $otherHostId = $this->insertHost('repo-other-host');
        $serviceId = $this->insertService('repo-ping', $hostId);

        $service = $this->repository->findService(new HostId($hostId), new ServiceId($serviceId), self::admin());

        self::assertNotNull($service);
        self::assertSame('repo-ping', $service->name);
        self::assertSame('repo-host', $service->host->name);
        self::assertNull($this->repository->findService(new HostId($otherHostId), new ServiceId($serviceId), self::admin()));
    }

    public function testAServiceOfAHostGroupIsAServiceOfEachOfItsHosts(): void
    {
        $hostId = $this->insertHost('repo-host');
        $outsiderId = $this->insertHost('repo-outsider');
        $hostGroupId = $this->insertHostGroup('repo-hg', [$hostId]);
        $serviceId = $this->insertHostGroupService('repo-memory', $hostGroupId);

        self::assertNotNull($this->repository->findService(new HostId($hostId), new ServiceId($serviceId), self::admin()));
        self::assertNull($this->repository->findService(new HostId($outsiderId), new ServiceId($serviceId), self::admin()));
    }

    public function testARestrictedUserFindsTheServicesTheAclCacheGrantsOnTheHostOnly(): void
    {
        $hostId = $this->insertHost('repo-host');
        $otherHostId = $this->insertHost('repo-other-host');
        $hostGroupId = $this->insertHostGroup('repo-hg', [$hostId, $otherHostId]);
        $serviceId = $this->insertHostGroupService('repo-memory', $hostGroupId);
        $user = $this->restrictedUser('repo-user');
        $accessGroupId = $this->insertAccessGroup($user->userId->value, 'repo-group');
        $this->grantService($accessGroupId, $otherHostId, $serviceId);
        // the host alone does not grant its services
        $this->grantHost($accessGroupId, $hostId);

        self::assertNull($this->repository->findService(new HostId($hostId), new ServiceId($serviceId), $user));
        self::assertNotNull($this->repository->findService(new HostId($otherHostId), new ServiceId($serviceId), $user));
    }

    public function testTheTotalsAreThoseOfTheServiceOnTheHost(): void
    {
        $hostId = $this->insertHost('repo-host');
        $otherHostId = $this->insertHost('repo-other-host');
        $hostGroupId = $this->insertHostGroup('repo-hg', [$hostId, $otherHostId]);
        $serviceId = $this->insertHostGroupService('repo-memory', $hostGroupId);
        $monday = self::day('2026-11-02');
        $this->archiveServiceDay($hostId, $serviceId, $monday, ['ok' => 100, 'critical' => 10], ['critical' => 1]);
        $this->archiveServiceDay($otherHostId, $serviceId, $monday, ['ok' => 1_000]);

        $totals = $this->repository->getArchiveTotals(new HostId($hostId), new ServiceId($serviceId), self::window('2026-11-02', '2026-11-02'));
        $days = $this->repository->findDailyArchives(new HostId($hostId), new ServiceId($serviceId), self::window('2026-11-02', '2026-11-08'));

        self::assertSame(110.0, $totals->totalDuration());
        self::assertSame(1, $totals->alerts(AvailabilityStatusEnum::Critical));
        self::assertCount(1, $days);
    }

    public function testTheServicesOfAHostAreItsEnabledServicesListedOnce(): void
    {
        $hostId = $this->insertHost('repo-host');
        $hostGroupId = $this->insertHostGroup('repo-hg', [$hostId]);
        $direct = $this->insertService('repo-b-direct', $hostId);
        $both = $this->insertHostGroupService('repo-a-both', $hostGroupId);
        $this->connection->insert('host_service_relation', ['host_host_id' => $hostId, 'service_service_id' => $both]);
        $this->insertService('repo-c-disabled', $hostId, enabled: false);
        $this->archiveServiceDay($hostId, $direct, self::day('2026-11-02'), ['warning' => 42], ['warning' => 2]);

        $services = $this->repository->findHostServices(new HostId($hostId), $this->criteria());

        self::assertSame(['repo-a-both', 'repo-b-direct'], array_map(
            static fn (ServiceArchive $service): string => $service->service->name,
            iterator_to_array($services, false),
        ));
        self::assertSame(42.0, iterator_to_array($services, false)[1]->archive->duration(AvailabilityStatusEnum::Warning));
    }

    public function testTheServicesOfAHostArePagedAndCounted(): void
    {
        $hostId = $this->insertHost('repo-host');
        foreach (['repo-a', 'repo-b', 'repo-c'] as $name) {
            $this->insertService($name, $hostId);
        }

        $page = $this->repository->findHostServices(
            new HostId($hostId),
            $this->criteria()->withSort('name', 'DESC')->withPagination(new Pagination(2, 2)),
        );

        self::assertInstanceOf(Paginator::class, $page);
        self::assertSame(3, $page->getTotalItems());
        self::assertSame(['repo-a'], array_map(
            static fn (ServiceArchive $service): string => $service->service->name,
            iterator_to_array($page, false),
        ));
    }

    public function testAWindowWithoutReportingDayListsTheServicesWithNothingArchived(): void
    {
        $hostId = $this->insertHost('repo-host');
        $serviceId = $this->insertService('repo-ping', $hostId);
        $this->archiveServiceDay($hostId, $serviceId, self::day('2026-11-02'), ['ok' => 100]);

        $services = $this->repository->findHostServices(
            new HostId($hostId),
            AvailabilityMemberCriteria::forActor(ResourceTypeEnum::Service, self::admin(), self::window('2026-11-02', '2026-11-02', [7])),
        );

        self::assertCount(1, $services);
        self::assertSame(0.0, iterator_to_array($services, false)[0]->archive->totalDuration());
    }

    public function testTheAverageServiceIsTheAverageOfTheServicesOfTheHost(): void
    {
        $monday = self::day('2026-11-02');
        $hostId = $this->insertHost('repo-host');
        $otherHostId = $this->insertHost('repo-other');
        $direct = $this->insertService('repo-direct', $hostId);
        $inherited = $this->insertHostGroupService('repo-inherited', $this->insertHostGroup('repo-hg', [$hostId, $otherHostId]));
        $this->insertService('repo-disabled', $hostId, enabled: false);
        $this->archiveServiceDay($hostId, $direct, $monday, ['ok' => 86_400], ['ok' => 1]);
        $this->archiveServiceDay($hostId, $inherited, $monday, ['unknown' => 400, 'critical' => 86_000], ['critical' => 2]);
        // the same service on another host
        $this->archiveServiceDay($otherHostId, $inherited, $monday, ['critical' => 86_400], ['critical' => 9]);
        $duration = new ReportingDuration(7 * self::DAY, 7 * self::DAY);

        $archive = $this->repository->getHostServicesArchive(new HostId($hostId), self::admin(), self::window('2026-11-02', '2026-11-08'), $duration);

        self::assertAveragesTheMembers($this->repository->findHostServices(new HostId($hostId), $this->criteria()), $archive, $duration);
        self::assertSame(2, $archive->average->alerts(AvailabilityStatusEnum::Critical));
    }

    public function testTheServicesSortOnTheirAvailabilityThoseWithoutKnownTimeLast(): void
    {
        $monday = self::day('2026-11-02');
        $hostId = $this->insertHost('repo-host');
        $days = [
            'repo-a' => ['ok' => 400, 'downtime' => 86_000],
            'repo-b' => ['ok' => 80_000, 'warning' => 6_400],
            'repo-c' => ['critical' => 86_400],
            'repo-d' => null,
            'repo-e' => ['downtime' => 86_400],
        ];
        foreach ($days as $name => $durations) {
            $serviceId = $this->insertService($name, $hostId);
            if ($durations !== null) {
                $this->archiveServiceDay($hostId, $serviceId, $monday, $durations);
            }
        }
        $names = fn (string $direction): array => array_map(
            static fn (ServiceArchive $member): string => $member->service->name,
            iterator_to_array($this->repository->findHostServices(new HostId($hostId), $this->criteria()->withSort('availability', $direction)), false),
        );

        self::assertSame(['repo-c', 'repo-b', 'repo-a', 'repo-d', 'repo-e'], $names('ASC'));
        self::assertSame(['repo-a', 'repo-b', 'repo-c', 'repo-d', 'repo-e'], $names('DESC'));
    }

    private function criteria(): AvailabilityMemberCriteria
    {
        return AvailabilityMemberCriteria::forActor(ResourceTypeEnum::Service, self::admin(), self::window('2026-11-02', '2026-11-08'));
    }
}
