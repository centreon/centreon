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

use App\MonitoringConfiguration\Domain\Repository\Criteria\GraphCurveCriteria;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class GraphCurveCriteriaTest extends TestCase
{
    /**
     * @return iterable<string, array{\Closure(GraphCurveCriteria, string): GraphCurveCriteria, \Closure(GraphCurveCriteria): ?string}>
     */
    public static function filters(): iterable
    {
        yield 'name' => [
            static fn (GraphCurveCriteria $criteria, string $value): GraphCurveCriteria => $criteria->withName($value),
            static fn (GraphCurveCriteria $criteria): ?string => $criteria->getName(),
        ];

        yield 'metric name' => [
            static fn (GraphCurveCriteria $criteria, string $value): GraphCurveCriteria => $criteria->withMetricName($value),
            static fn (GraphCurveCriteria $criteria): ?string => $criteria->getMetricName(),
        ];

        yield 'name or metric name' => [
            static fn (GraphCurveCriteria $criteria, string $value): GraphCurveCriteria => $criteria->withNameOrMetricName($value),
            static fn (GraphCurveCriteria $criteria): ?string => $criteria->getNameOrMetricName(),
        ];
    }

    /**
     * @param \Closure(GraphCurveCriteria, string): GraphCurveCriteria $with
     * @param \Closure(GraphCurveCriteria): ?string $get
     */
    #[DataProvider('filters')]
    public function testAFilterReturnsACopy(\Closure $with, \Closure $get): void
    {
        $criteria = new GraphCurveCriteria();

        $filtered = $with($criteria, 'traffic');

        self::assertNotSame($criteria, $filtered);
        self::assertNull($get($criteria));
        self::assertSame('traffic', $get($filtered));
        // stringNotEmpty(), not notEmpty(): notEmpty() relies on empty(), which treats "0" as empty.
        self::assertSame('0', $get($with($criteria, '0')));
    }

    /**
     * @param \Closure(GraphCurveCriteria, string): GraphCurveCriteria $with
     */
    #[DataProvider('filters')]
    public function testAFilterRejectsAnEmptyValue(\Closure $with): void
    {
        $this->expectException(\InvalidArgumentException::class);

        $with(new GraphCurveCriteria(), '');
    }

    public function testItMapsTheSortableFieldsToTheirColumns(): void
    {
        self::assertSame(
            ['name' => 'name', 'metric_name' => 'ds_name', 'order' => 'ds_order', 'is_default' => 'default_tpl1'],
            (new GraphCurveCriteria())->getFieldMapping(),
        );
    }
}
