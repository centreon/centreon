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

use App\Reporting\Domain\Model\Availability\Availability;
use App\Reporting\Domain\Model\Availability\AvailabilityStatusEnum;
use App\Reporting\Domain\Model\Availability\HostArchive;
use App\Reporting\Domain\Model\Availability\MembersArchive;
use App\Reporting\Domain\Model\Availability\ServiceArchive;
use App\Reporting\Domain\Model\Period\ArchiveWindow;
use App\Reporting\Domain\Model\Period\ReportingDuration;
use App\Reporting\Domain\Model\Period\ReportingPeriod;
use App\Reporting\Domain\Model\Period\ReportingTimeSettings;
use App\Reporting\Infrastructure\Dbal\ArchiveSql;
use App\Reporting\Infrastructure\Dbal\ArchiveTotalsTransformer;
use App\Reporting\Infrastructure\Dbal\DailyArchiveTransformer;
use App\Reporting\Infrastructure\Dbal\HostArchiveTransformer;
use App\Reporting\Infrastructure\Dbal\MembersArchiveTransformer;
use App\Reporting\Infrastructure\Dbal\ServiceArchiveTransformer;
use App\Security\Domain\Aggregate\ActingUser;
use App\Security\Domain\Aggregate\UserId;
use App\Security\Domain\Service\AccessScopeResolver;
use Doctrine\DBAL\Connection;
use Tests\App\Reporting\Infrastructure\AvailabilityFixtures;
use Webmozart\Assert\Assert;

/**
 * Requires the using class to extend Symfony\Bundle\FrameworkBundle\Test\KernelTestCase.
 */
trait DbalRepositoryTestTrait
{
    use AvailabilityFixtures;

    private function connect(): void
    {
        /** @var Connection $connection */
        $connection = self::getContainer()->get('doctrine.dbal.default_connection');
        $this->connection = $connection;
    }

    private function archiveSql(): ArchiveSql
    {
        $realTimeConnection = self::getContainer()->get('doctrine.dbal.realtime_connection');
        Assert::isInstanceOf($realTimeConnection, Connection::class);
        $database = $realTimeConnection->getDatabase();
        Assert::stringNotEmpty($database);

        return new ArchiveSql($this->connection, $database);
    }

    private function accessScopes(): AccessScopeResolver
    {
        $resolver = self::getContainer()->get(AccessScopeResolver::class);
        Assert::isInstanceOf($resolver, AccessScopeResolver::class);

        return $resolver;
    }

    private function archiveTotalsTransformer(): ArchiveTotalsTransformer
    {
        return new ArchiveTotalsTransformer();
    }

    private function dailyArchiveTransformer(): DailyArchiveTransformer
    {
        return new DailyArchiveTransformer(new ArchiveTotalsTransformer());
    }

    private function hostArchiveTransformer(): HostArchiveTransformer
    {
        return new HostArchiveTransformer(new ArchiveTotalsTransformer());
    }

    private function serviceArchiveTransformer(): ServiceArchiveTransformer
    {
        return new ServiceArchiveTransformer(new ArchiveTotalsTransformer());
    }

    private function membersArchiveTransformer(): MembersArchiveTransformer
    {
        return new MembersArchiveTransformer(new ArchiveTotalsTransformer());
    }

    /**
     * The average the listing of the same members gives, worked out one member after the other.
     *
     * @param iterable<HostArchive|ServiceArchive> $members
     */
    private static function assertAveragesTheMembers(iterable $members, MembersArchive $archive, ReportingDuration $duration): void
    {
        $type = $archive->average->type;
        $count = 0;
        $durations = array_fill_keys(array_map(static fn (AvailabilityStatusEnum $status): string => $status->value, $type->statuses()), 0.0);
        $alerts = 0;
        foreach ($members as $member) {
            $count++;
            $availability = Availability::overPeriod($member->archive, $duration);
            $alerts += $availability->totalAlerts;
            foreach ($availability->statuses as $status) {
                $durations[$status->status->value] += $status->duration;
            }
        }

        self::assertGreaterThan(1, $count);
        self::assertSame($count, $archive->count);
        foreach ($type->statuses() as $status) {
            self::assertEqualsWithDelta($durations[$status->value] / $count, $archive->average->duration($status), 0.001, $status->value);
        }
        self::assertSame($alerts, Availability::ofAverageMember($archive, $duration)->totalAlerts);
    }

    private static function admin(): ActingUser
    {
        return new ActingUser(new UserId(1), true);
    }

    private function restrictedUser(string $alias): ActingUser
    {
        return new ActingUser(new UserId($this->insertContact($alias)), false);
    }

    /**
     * The days, both included, every day or only some of the week, ISO-8601 numbered.
     *
     * @param list<int> $weekdays
     */
    private static function window(string $first, string $last, array $weekdays = [1, 2, 3, 4, 5, 6, 7]): ArchiveWindow
    {
        $utc = new \DateTimeZone('UTC');
        $period = ReportingPeriod::fromDays(
            new \DateTimeImmutable($first, $utc),
            new \DateTimeImmutable($last, $utc),
            new \DateTimeImmutable('2100-01-01', $utc),
        );

        return (new ReportingTimeSettings($weekdays, 0, 86_400))->archiveWindowOf($period);
    }
}
