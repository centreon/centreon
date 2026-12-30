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

namespace Tests\App\ActivityLogging\Domain\Repository\Criteria;

use App\ActivityLogging\Domain\Aggregate\ActionEnum;
use App\ActivityLogging\Domain\Aggregate\ActorId;
use App\ActivityLogging\Domain\Aggregate\TargetId;
use App\ActivityLogging\Domain\Aggregate\TargetTypeEnum;
use App\ActivityLogging\Domain\Repository\Criteria\ActivityLogCriteria;
use PHPUnit\Framework\TestCase;

final class ActivityLogCriteriaTest extends TestCase
{
    // Sort and pagination immutability are covered generically by the shared criteria trait tests.

    public function testItCanOnlyBeBuiltAsAnExplicitlyUnscopedListing(): void
    {
        $constructor = (new \ReflectionClass(ActivityLogCriteria::class))->getConstructor();

        self::assertNotNull($constructor);
        self::assertTrue($constructor->isPrivate());
    }

    public function testWithNameRejectsAnEmptyName(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        ActivityLogCriteria::unscoped()->withName('');
    }

    public function testWithNameAcceptsTheLiteralZero(): void
    {
        self::assertSame('0', ActivityLogCriteria::unscoped()->withName('0')->getName());
    }

    public function testEachFilterReturnsACopyCarryingItsValues(): void
    {
        $dateFrom = new \DateTimeImmutable('2026-11-01T00:00:00+00:00');
        $dateTo = new \DateTimeImmutable('2026-11-30T23:59:59+00:00');
        $criteria = ActivityLogCriteria::unscoped();

        $copies = [
            $criteria->withName('cpu'),
            $criteria->withActorIds(new ActorId(1), new ActorId(2)),
            $criteria->withTargetTypes(TargetTypeEnum::Host, TargetTypeEnum::Service),
            $criteria->withTargetId(new TargetId(7)),
            $criteria->withActions(ActionEnum::Add, ActionEnum::Delete),
            $criteria->withDateFrom($dateFrom),
            $criteria->withDateTo($dateTo),
        ];

        foreach ($copies as $copy) {
            self::assertNotSame($criteria, $copy);
        }
        self::assertEquals(ActivityLogCriteria::unscoped(), $criteria);

        self::assertSame('cpu', $copies[0]->getName());
        self::assertEquals([new ActorId(1), new ActorId(2)], $copies[1]->getActorIds());
        self::assertSame([TargetTypeEnum::Host, TargetTypeEnum::Service], $copies[2]->getTargetTypes());
        self::assertEquals(new TargetId(7), $copies[3]->getTargetId());
        self::assertSame([ActionEnum::Add, ActionEnum::Delete], $copies[4]->getActions());
        self::assertSame($dateFrom, $copies[5]->getDateFrom());
        self::assertSame($dateTo, $copies[6]->getDateTo());
    }

    public function testOnlyTheDateIsSortable(): void
    {
        self::assertSame(['date' => 'action_log_date'], ActivityLogCriteria::unscoped()->getFieldMapping());
    }
}
