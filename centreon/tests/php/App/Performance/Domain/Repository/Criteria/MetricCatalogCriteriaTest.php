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

namespace Tests\App\Performance\Domain\Repository\Criteria;

use App\Performance\Domain\Repository\Criteria\MetricCatalogCriteria;
use PHPUnit\Framework\TestCase;
use Tests\App\Security\Infrastructure\Double\TestActingUsers;
use Webmozart\Assert\InvalidArgumentException;

/**
 * The criteria are always scoped to an actor, and refuse a filter that would widen the lookup.
 */
final class MetricCatalogCriteriaTest extends TestCase
{
    public function testItIsAlwaysScopedToItsActor(): void
    {
        $actor = TestActingUsers::restricted(7);

        self::assertSame($actor, MetricCatalogCriteria::forActor($actor)->actor);
    }

    public function testFiltersAreImmutableAndDeduplicated(): void
    {
        $criteria = MetricCatalogCriteria::forActor(TestActingUsers::restricted(7));
        $filtered = $criteria->withMetricIds([3, 1, 3]);

        self::assertSame([], $criteria->getMetricIds());
        self::assertSame([3, 1], $filtered->getMetricIds());
    }

    /**
     * An empty list would read as "no filter": it would widen the lookup to every metric instead of none.
     */
    public function testAnEmptyIdListIsRefused(): void
    {
        $this->expectException(InvalidArgumentException::class);

        MetricCatalogCriteria::forActor(TestActingUsers::restricted(7))->withMetricIds([]);
    }

    public function testANonPositiveIdIsRefused(): void
    {
        $this->expectException(InvalidArgumentException::class);

        MetricCatalogCriteria::forActor(TestActingUsers::restricted(7))->withHostIds([0]);
    }

    public function testTooManyIdsAreRefused(): void
    {
        $this->expectException(InvalidArgumentException::class);

        MetricCatalogCriteria::forActor(TestActingUsers::restricted(7))
            ->withMetricIds(range(1, MetricCatalogCriteria::MAX_IDS_PER_FILTER + 1));
    }

    public function testAnEmptyNameIsRefused(): void
    {
        $this->expectException(InvalidArgumentException::class);

        MetricCatalogCriteria::forActor(TestActingUsers::restricted(7))->withHostName('');
    }
}
