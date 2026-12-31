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

namespace Tests\App\MonitoringConfiguration\Domain\Repository\Criteria;

use App\MonitoringConfiguration\Domain\Aggregate\HostCategory\HostCategoryId;
use App\MonitoringConfiguration\Domain\Repository\Criteria\HostCategoryCriteria;
use App\Security\Domain\Aggregate\AccessScope;
use App\Security\Domain\Aggregate\ActingUser;
use App\Shared\Domain\Repository\SortDirectionEnum;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\App\Security\Infrastructure\Double\TestActingUsers;

final class HostCategoryCriteriaTest extends TestCase
{
    // Pagination immutability is already covered generically by PaginableCriteriaTest, since
    // HostCategoryCriteria only wires in PaginableCriteriaTrait without overriding its behavior.

    public function testWithNameRejectsAnEmptyName(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        HostCategoryCriteria::unscoped()->withName('');
    }

    public function testWithNameAcceptsTheLiteralZero(): void
    {
        // stringNotEmpty(), not notEmpty(): notEmpty() relies on empty(), which treats "0" as empty.
        self::assertSame('0', HostCategoryCriteria::unscoped()->withName('0')->getName());
    }

    public function testWithNameReturnsACopyKeepingTheActor(): void
    {
        $criteria = HostCategoryCriteria::forActor(TestActingUsers::restricted(7));

        $withName = $criteria->withName('Web-Servers');

        self::assertNotSame($criteria, $withName);
        self::assertNull($criteria->getName());
        self::assertSame('Web-Servers', $withName->getName());
        self::assertSame([7], $withName->accessScope($this->scopeOf(...), HostCategoryId::class)->allowedIdValues());
    }

    /**
     * @return iterable<string, array{\Closure(HostCategoryCriteria, string): HostCategoryCriteria}>
     */
    public static function provideTextFilters(): iterable
    {
        yield 'alias' => [static fn (HostCategoryCriteria $criteria, string $value): HostCategoryCriteria => $criteria->withAlias($value)];

        yield 'name or alias' => [static fn (HostCategoryCriteria $criteria, string $value): HostCategoryCriteria => $criteria->withNameOrAlias($value)];
    }

    /**
     * @param \Closure(HostCategoryCriteria, string): HostCategoryCriteria $with
     */
    #[DataProvider('provideTextFilters')]
    public function testATextFilterRejectsAnEmptyValue(\Closure $with): void
    {
        $this->expectException(\InvalidArgumentException::class);

        $with(HostCategoryCriteria::unscoped(), '');
    }

    public function testTheTextFiltersAcceptTheLiteralZeroAndLeaveTheOriginalUntouched(): void
    {
        $criteria = HostCategoryCriteria::unscoped();

        self::assertSame('0', $criteria->withAlias('0')->getAlias());
        self::assertSame('0', $criteria->withNameOrAlias('0')->getNameOrAlias());
        self::assertNull($criteria->getAlias());
        self::assertNull($criteria->getNameOrAlias());
    }

    public function testWithActivatedReturnsACopy(): void
    {
        $criteria = HostCategoryCriteria::unscoped();

        self::assertFalse($criteria->withActivated(false)->getActivated());
        self::assertTrue($criteria->withActivated(true)->getActivated());
        self::assertNull($criteria->getActivated());
    }

    public function testItSortsOnlyOnTheNameAndTheStatusColumns(): void
    {
        self::assertSame(['name' => 'hc_name', 'activated' => 'hc_activate'], HostCategoryCriteria::unscoped()->getFieldMapping());
        self::assertSame(
            ['activated' => SortDirectionEnum::DESC],
            HostCategoryCriteria::unscoped()->withSort('activated', 'DESC')->getSort(),
        );
    }

    public function testForActorScopesToWhatTheActorMayAccess(): void
    {
        $scope = HostCategoryCriteria::forActor(TestActingUsers::restricted(7))->accessScope($this->scopeOf(...), HostCategoryId::class);

        self::assertSame([7], $scope->allowedIdValues());
    }

    public function testAnUnscopedCriteriaIsUnrestricted(): void
    {
        $scope = HostCategoryCriteria::unscoped()->accessScope(
            static fn (ActingUser $actor): never => self::fail('An unscoped criteria must not resolve any scope.'),
            HostCategoryId::class,
        );

        self::assertTrue($scope->isUnrestricted());
    }

    public function testACriteriaCannotBeBuiltWithoutChoosingItsScope(): void
    {
        // Fail closed by construction: only forActor() and unscoped() build a criteria.
        self::assertTrue((new \ReflectionMethod(HostCategoryCriteria::class, '__construct'))->isPrivate());
    }

    /**
     * @return AccessScope<HostCategoryId>
     */
    private function scopeOf(ActingUser $actor): AccessScope
    {
        return AccessScope::restrictedTo(HostCategoryId::class, [new HostCategoryId($actor->userId->value)]);
    }
}
