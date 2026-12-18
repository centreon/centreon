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

use App\Monitoring\Domain\Model\Resource\MonitoredResourceTypeEnum;
use App\Monitoring\Domain\Repository\Criteria\CommentCriteria;
use App\Security\Domain\Aggregate\AccessGroupId;
use App\Security\Domain\Aggregate\AccessScope;
use App\Security\Domain\Aggregate\ActingUser;
use App\Shared\Domain\Repository\SortDirectionEnum;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\App\Security\Infrastructure\Double\TestActingUsers;

final class CommentCriteriaTest extends TestCase
{
    /**
     * @return iterable<string, array{\Closure(CommentCriteria, string): CommentCriteria, \Closure(CommentCriteria): ?string}>
     */
    public static function provideTextFilters(): iterable
    {
        yield 'search' => [
            static fn (CommentCriteria $criteria, string $value): CommentCriteria => $criteria->withSearch($value),
            static fn (CommentCriteria $criteria): ?string => $criteria->getSearch(),
        ];

        yield 'host name' => [
            static fn (CommentCriteria $criteria, string $value): CommentCriteria => $criteria->withHostName($value),
            static fn (CommentCriteria $criteria): ?string => $criteria->getHostName(),
        ];

        yield 'service name' => [
            static fn (CommentCriteria $criteria, string $value): CommentCriteria => $criteria->withServiceName($value),
            static fn (CommentCriteria $criteria): ?string => $criteria->getServiceName(),
        ];

        yield 'author' => [
            static fn (CommentCriteria $criteria, string $value): CommentCriteria => $criteria->withAuthor($value),
            static fn (CommentCriteria $criteria): ?string => $criteria->getAuthor(),
        ];

        yield 'text' => [
            static fn (CommentCriteria $criteria, string $value): CommentCriteria => $criteria->withCommentText($value),
            static fn (CommentCriteria $criteria): ?string => $criteria->getCommentText(),
        ];
    }

    /**
     * @param \Closure(CommentCriteria, string): CommentCriteria $with
     * @param \Closure(CommentCriteria): ?string $get
     */
    #[DataProvider('provideTextFilters')]
    public function testATextFilterReturnsACopyKeepingTheActor(\Closure $with, \Closure $get): void
    {
        $criteria = CommentCriteria::forActor(TestActingUsers::restricted(7));

        $filtered = $with($criteria, 'disk');

        self::assertNotSame($criteria, $filtered);
        self::assertNull($get($criteria));
        self::assertSame('disk', $get($filtered));
        self::assertSame([7], $filtered->accessScope($this->scopeOf(...), AccessGroupId::class)->allowedIdValues());
    }

    /**
     * @param \Closure(CommentCriteria, string): CommentCriteria $with
     * @param \Closure(CommentCriteria): ?string $get
     */
    #[DataProvider('provideTextFilters')]
    public function testATextFilterAcceptsTheLiteralZero(\Closure $with, \Closure $get): void
    {
        // stringNotEmpty(), not notEmpty(): notEmpty() relies on empty(), which treats "0" as empty.
        self::assertSame('0', $get($with(CommentCriteria::unscoped(), '0')));
    }

    /**
     * @param \Closure(CommentCriteria, string): CommentCriteria $with
     */
    #[DataProvider('provideTextFilters')]
    public function testATextFilterRejectsAnEmptyValue(\Closure $with): void
    {
        $this->expectException(\InvalidArgumentException::class);

        $with(CommentCriteria::unscoped(), '');
    }

    public function testWithResourceTypeReturnsACopy(): void
    {
        $criteria = CommentCriteria::unscoped();

        self::assertSame(MonitoredResourceTypeEnum::Host, $criteria->withResourceType(MonitoredResourceTypeEnum::Host)->getResourceType());
        self::assertSame(MonitoredResourceTypeEnum::Service, $criteria->withResourceType(MonitoredResourceTypeEnum::Service)->getResourceType());
        self::assertNull($criteria->getResourceType());
    }

    public function testWithPersistentReturnsACopy(): void
    {
        $criteria = CommentCriteria::unscoped();

        self::assertTrue($criteria->withPersistent(true)->getPersistent());
        self::assertFalse($criteria->withPersistent(false)->getPersistent());
        self::assertNull($criteria->getPersistent());
    }

    public function testItSortsOnTheEntryTimeTheNamesAndTheAuthor(): void
    {
        self::assertSame(
            [
                'entry_time' => 'c.entry_time',
                'host_name' => 'h.name',
                // the name users know a service by, which is what the service name filter matches too
                'service_name' => 's.display_name',
                'author' => 'c.author',
            ],
            CommentCriteria::unscoped()->getFieldMapping(),
        );
        self::assertSame(
            ['entry_time' => SortDirectionEnum::DESC],
            CommentCriteria::unscoped()->withSort('entry_time', 'DESC')->getSort(),
        );
    }

    public function testForActorScopesToTheAccessGroupsOfTheActor(): void
    {
        $scope = CommentCriteria::forActor(TestActingUsers::restricted(7))->accessScope($this->scopeOf(...), AccessGroupId::class);

        self::assertSame([7], $scope->allowedIdValues());
    }

    public function testAnUnscopedCriteriaIsUnrestricted(): void
    {
        $scope = CommentCriteria::unscoped()->accessScope(
            static fn (ActingUser $actor): never => self::fail('An unscoped criteria must not resolve any scope.'),
            AccessGroupId::class,
        );

        self::assertTrue($scope->isUnrestricted());
    }

    public function testACriteriaCannotBeBuiltWithoutChoosingItsScope(): void
    {
        // Fail closed by construction: only forActor() and unscoped() build a criteria.
        self::assertTrue((new \ReflectionMethod(CommentCriteria::class, '__construct'))->isPrivate());
    }

    /**
     * @return AccessScope<AccessGroupId>
     */
    private function scopeOf(ActingUser $actor): AccessScope
    {
        return AccessScope::restrictedTo(AccessGroupId::class, [new AccessGroupId($actor->userId->value)]);
    }
}
