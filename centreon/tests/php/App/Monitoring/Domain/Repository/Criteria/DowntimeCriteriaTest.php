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

namespace Tests\App\Monitoring\Domain\Repository\Criteria;

use App\Monitoring\Domain\Model\Downtime\DowntimeStatusEnum;
use App\Monitoring\Domain\Model\Resource\MonitoredResourceTypeEnum;
use App\Monitoring\Domain\Repository\Criteria\DowntimeCriteria;
use App\Security\Domain\Aggregate\AccessGroupId;
use App\Security\Domain\Aggregate\AccessScope;
use App\Security\Domain\Aggregate\ActingUser;
use App\Shared\Domain\Repository\SortDirectionEnum;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\App\Security\Infrastructure\Double\TestActingUsers;

final class DowntimeCriteriaTest extends TestCase
{
    /**
     * @return iterable<string, array{\Closure(DowntimeCriteria, string): DowntimeCriteria, \Closure(DowntimeCriteria): ?string}>
     */
    public static function provideTextFilters(): iterable
    {
        yield 'search' => [
            static fn (DowntimeCriteria $criteria, string $value): DowntimeCriteria => $criteria->withSearch($value),
            static fn (DowntimeCriteria $criteria): ?string => $criteria->getSearch(),
        ];

        yield 'host name' => [
            static fn (DowntimeCriteria $criteria, string $value): DowntimeCriteria => $criteria->withHostName($value),
            static fn (DowntimeCriteria $criteria): ?string => $criteria->getHostName(),
        ];

        yield 'service name' => [
            static fn (DowntimeCriteria $criteria, string $value): DowntimeCriteria => $criteria->withServiceName($value),
            static fn (DowntimeCriteria $criteria): ?string => $criteria->getServiceName(),
        ];

        yield 'author' => [
            static fn (DowntimeCriteria $criteria, string $value): DowntimeCriteria => $criteria->withAuthor($value),
            static fn (DowntimeCriteria $criteria): ?string => $criteria->getAuthor(),
        ];

        yield 'comment' => [
            static fn (DowntimeCriteria $criteria, string $value): DowntimeCriteria => $criteria->withComment($value),
            static fn (DowntimeCriteria $criteria): ?string => $criteria->getComment(),
        ];
    }

    /**
     * @param \Closure(DowntimeCriteria, string): DowntimeCriteria $with
     * @param \Closure(DowntimeCriteria): ?string $get
     */
    #[DataProvider('provideTextFilters')]
    public function testATextFilterReturnsACopyKeepingTheActor(\Closure $with, \Closure $get): void
    {
        $criteria = DowntimeCriteria::forActor(TestActingUsers::restricted(7));

        $filtered = $with($criteria, 'disk');

        self::assertNotSame($criteria, $filtered);
        self::assertNull($get($criteria));
        self::assertSame('disk', $get($filtered));
        self::assertSame([7], $filtered->accessScope($this->scopeOf(...), AccessGroupId::class)->allowedIdValues());
    }

    /**
     * @param \Closure(DowntimeCriteria, string): DowntimeCriteria $with
     * @param \Closure(DowntimeCriteria): ?string $get
     */
    #[DataProvider('provideTextFilters')]
    public function testATextFilterAcceptsTheLiteralZero(\Closure $with, \Closure $get): void
    {
        // stringNotEmpty(), not notEmpty(): notEmpty() relies on empty(), which treats "0" as empty.
        self::assertSame('0', $get($with(DowntimeCriteria::unscoped(), '0')));
    }

    /**
     * @param \Closure(DowntimeCriteria, string): DowntimeCriteria $with
     */
    #[DataProvider('provideTextFilters')]
    public function testATextFilterRejectsAnEmptyValue(\Closure $with): void
    {
        $this->expectException(\InvalidArgumentException::class);

        $with(DowntimeCriteria::unscoped(), '');
    }

    public function testWithResourceTypeReturnsACopy(): void
    {
        $criteria = DowntimeCriteria::unscoped();

        self::assertSame(MonitoredResourceTypeEnum::Host, $criteria->withResourceType(MonitoredResourceTypeEnum::Host)->getResourceType());
        self::assertSame(MonitoredResourceTypeEnum::Service, $criteria->withResourceType(MonitoredResourceTypeEnum::Service)->getResourceType());
        self::assertNull($criteria->getResourceType());
    }

    public function testWithRecurrentReturnsACopy(): void
    {
        $criteria = DowntimeCriteria::unscoped();

        self::assertTrue($criteria->withRecurrent(true)->getRecurrent());
        self::assertFalse($criteria->withRecurrent(false)->getRecurrent());
        self::assertNull($criteria->getRecurrent());
    }

    public function testWithoutStatusEveryStatusIsListed(): void
    {
        self::assertSame([], DowntimeCriteria::unscoped()->getStatuses());
    }

    public function testWithStatusesReturnsACopyWithoutDuplicates(): void
    {
        $criteria = DowntimeCriteria::unscoped();

        $readAt = new \DateTimeImmutable('@1700000000');

        $filtered = $criteria->withStatuses([DowntimeStatusEnum::InProgress, DowntimeStatusEnum::Scheduled, DowntimeStatusEnum::InProgress], $readAt);

        self::assertSame([DowntimeStatusEnum::InProgress, DowntimeStatusEnum::Scheduled], $filtered->getStatuses());
        self::assertSame($readAt, $filtered->getStatusesAt());
        self::assertSame([], $criteria->getStatuses());
        self::assertNull($criteria->getStatusesAt());
    }

    public function testWithStatusesRejectsAnEmptyList(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        /** @phpstan-ignore argument.type (the empty list is the case refused) */
        DowntimeCriteria::unscoped()->withStatuses([], new \DateTimeImmutable());
    }

    public function testItSortsOnTheTimesTheNamesAndTheAuthor(): void
    {
        self::assertSame(
            [
                'start_time' => 'd.start_time',
                'end_time' => 'd.end_time',
                'entry_time' => 'd.entry_time',
                'host_name' => 'h.name',
                // the name users know a service by, which is what the service name filter matches too
                'service_name' => 's.display_name',
                'author' => 'd.author',
            ],
            DowntimeCriteria::unscoped()->getFieldMapping(),
        );
        self::assertSame(
            ['start_time' => SortDirectionEnum::DESC],
            DowntimeCriteria::unscoped()->withSort('start_time', 'DESC')->getSort(),
        );
    }

    public function testForActorScopesToTheAccessGroupsOfTheActor(): void
    {
        $scope = DowntimeCriteria::forActor(TestActingUsers::restricted(7))->accessScope($this->scopeOf(...), AccessGroupId::class);

        self::assertSame([7], $scope->allowedIdValues());
    }

    public function testAnUnscopedCriteriaIsUnrestricted(): void
    {
        $scope = DowntimeCriteria::unscoped()->accessScope(
            static fn (ActingUser $actor): never => self::fail('An unscoped criteria must not resolve any scope.'),
            AccessGroupId::class,
        );

        self::assertTrue($scope->isUnrestricted());
    }

    public function testACriteriaCannotBeBuiltWithoutChoosingItsScope(): void
    {
        // Fail closed by construction: only forActor() and unscoped() build a criteria.
        self::assertTrue((new \ReflectionMethod(DowntimeCriteria::class, '__construct'))->isPrivate());
    }

    /**
     * @return AccessScope<AccessGroupId>
     */
    private function scopeOf(ActingUser $actor): AccessScope
    {
        return AccessScope::restrictedTo(AccessGroupId::class, [new AccessGroupId($actor->userId->value)]);
    }
}
