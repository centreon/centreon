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

use App\Monitoring\Domain\Repository\Criteria\HostGroupHealthCriteria;
use App\MonitoringConfiguration\Domain\Aggregate\HostGroup\HostGroupId;
use App\Security\Domain\Aggregate\AccessScope;
use App\Security\Domain\Aggregate\ActingUser;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\App\Security\Infrastructure\Double\TestActingUsers;
use Webmozart\Assert\InvalidArgumentException;

final class HostGroupHealthCriteriaTest extends TestCase
{
    public function testItDefaultsToNoHostGroupAndTheMaximumHostLimit(): void
    {
        $criteria = HostGroupHealthCriteria::forActor(TestActingUsers::restricted(7));

        self::assertSame([], $criteria->getHostGroupIds());
        self::assertSame(HostGroupHealthCriteria::MAX_HOSTS_PER_GROUP, $criteria->getHostLimit());
        self::assertFalse($criteria->ignoresHandledProblems());
    }

    public function testItKeepsWhetherHandledProblemsAreIgnoredWithoutChangingTheOriginal(): void
    {
        $criteria = HostGroupHealthCriteria::forActor(TestActingUsers::restricted(7));

        self::assertTrue($criteria->withIgnoreHandledProblems(true)->ignoresHandledProblems());
        self::assertFalse($criteria->ignoresHandledProblems());
    }

    public function testItKeepsTheRequestedHostGroupsAndLimitWithoutChangingTheOriginal(): void
    {
        $criteria = HostGroupHealthCriteria::forActor(TestActingUsers::restricted(7));
        $narrowed = $criteria->withHostGroupIds([4, 2])->withHostLimit(10);

        self::assertSame([4, 2], $narrowed->getHostGroupIds());
        self::assertSame(10, $narrowed->getHostLimit());
        self::assertSame([], $criteria->getHostGroupIds());
    }

    /**
     * @param list<int> $hostGroupIds
     */
    #[DataProvider('invalidHostGroupIds')]
    public function testItRejectsInvalidHostGroupIds(array $hostGroupIds): void
    {
        $this->expectException(InvalidArgumentException::class);

        HostGroupHealthCriteria::forActor(TestActingUsers::restricted(7))->withHostGroupIds($hostGroupIds);
    }

    /**
     * @return iterable<string, array{list<int>}>
     */
    public static function invalidHostGroupIds(): iterable
    {
        yield 'none' => [[]];

        yield 'zero' => [[0]];

        yield 'duplicated' => [[3, 3]];

        yield 'too many' => [range(1, HostGroupHealthCriteria::MAX_HOST_GROUPS + 1)];
    }

    #[DataProvider('invalidHostLimits')]
    public function testItRejectsAHostLimitOutOfRange(int $hostLimit): void
    {
        $this->expectException(InvalidArgumentException::class);

        HostGroupHealthCriteria::forActor(TestActingUsers::restricted(7))->withHostLimit($hostLimit);
    }

    /**
     * @return iterable<string, array{int}>
     */
    public static function invalidHostLimits(): iterable
    {
        yield 'zero' => [0];

        yield 'above the maximum' => [HostGroupHealthCriteria::MAX_HOSTS_PER_GROUP + 1];
    }

    public function testAnActorScopedCriteriaResolvesTheActorsScope(): void
    {
        $restricted = AccessScope::restrictedTo(HostGroupId::class, [new HostGroupId(4)]);

        $scope = HostGroupHealthCriteria::forActor(TestActingUsers::restricted(7))
            ->accessScope(static fn (ActingUser $actor): AccessScope => $restricted, HostGroupId::class);

        self::assertSame($restricted, $scope);
    }
}
