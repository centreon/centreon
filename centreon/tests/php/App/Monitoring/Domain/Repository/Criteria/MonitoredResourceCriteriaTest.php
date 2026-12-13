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

use App\Monitoring\Domain\Repository\Criteria\MonitoredResourceCriteria;
use App\Security\Domain\Aggregate\AccessGroupId;
use App\Security\Domain\Aggregate\AccessScope;
use App\Security\Domain\Aggregate\ActingUser;
use App\Shared\Domain\Repository\SortDirectionEnum;
use PHPUnit\Framework\TestCase;
use Tests\App\Security\Infrastructure\Double\TestActingUsers;

final class MonitoredResourceCriteriaTest extends TestCase
{
    public function testWithNameReturnsACopyKeepingTheActor(): void
    {
        $criteria = MonitoredResourceCriteria::forActor(TestActingUsers::restricted(7));

        $withName = $criteria->withName('web');

        self::assertNotSame($criteria, $withName);
        self::assertNull($criteria->getName());
        self::assertSame('web', $withName->getName());
        self::assertSame([7], $withName->accessScope($this->scopeOf(...), AccessGroupId::class)->allowedIdValues());
    }

    public function testWithNameAcceptsTheLiteralZero(): void
    {
        // stringNotEmpty(), not notEmpty(): notEmpty() relies on empty(), which treats "0" as empty.
        self::assertSame('0', MonitoredResourceCriteria::unscoped()->withName('0')->getName());
    }

    public function testWithNameRejectsAnEmptyName(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        MonitoredResourceCriteria::unscoped()->withName('');
    }

    public function testTheIdFiltersReturnACopy(): void
    {
        $criteria = MonitoredResourceCriteria::unscoped();

        $filtered = $criteria->withHostId(12)->withServiceId(34);

        self::assertSame([12, 34], [$filtered->getHostId(), $filtered->getServiceId()]);
        self::assertSame([null, null], [$criteria->getHostId(), $criteria->getServiceId()]);
    }

    public function testAnIdFilterRejectsAnIdThatIsNotPositive(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        MonitoredResourceCriteria::unscoped()->withServiceId(0);
    }

    public function testItSortsOnTheNameOnly(): void
    {
        self::assertSame(['name' => 'h.name'], MonitoredResourceCriteria::unscoped()->getFieldMapping());
        self::assertSame(['name' => SortDirectionEnum::DESC], MonitoredResourceCriteria::unscoped()->withSort('name', 'DESC')->getSort());
    }

    public function testAnUnscopedCriteriaIsUnrestricted(): void
    {
        $scope = MonitoredResourceCriteria::unscoped()->accessScope(
            static fn (ActingUser $actor): never => self::fail('An unscoped criteria must not resolve any scope.'),
            AccessGroupId::class,
        );

        self::assertTrue($scope->isUnrestricted());
    }

    public function testACriteriaCannotBeBuiltWithoutChoosingItsScope(): void
    {
        // Fail closed by construction: only forActor() and unscoped() build a criteria.
        self::assertTrue((new \ReflectionMethod(MonitoredResourceCriteria::class, '__construct'))->isPrivate());
    }

    /**
     * @return AccessScope<AccessGroupId>
     */
    private function scopeOf(ActingUser $actor): AccessScope
    {
        return AccessScope::restrictedTo(AccessGroupId::class, [new AccessGroupId($actor->userId->value)]);
    }
}
