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

namespace Tests\App\Performance\Domain\Model;

use App\Performance\Domain\Model\CurveInterpolationEnum;
use App\Performance\Domain\Model\DisplayTypeEnum;
use App\Performance\Domain\Model\GraphDisplay;
use App\Performance\Domain\Model\SamplingAggregationEnum;
use App\Performance\Domain\Model\SamplingIntervalEnum;
use App\Performance\Domain\Model\SavedGraph;
use App\Performance\Domain\Model\SeriesDisplay;
use PHPUnit\Framework\TestCase;
use Webmozart\Assert\InvalidArgumentException;

/**
 * The invariants of a saved graph display, and how it follows the metrics of its graph.
 */
final class GraphDisplayTest extends TestCase
{
    public function testAMetricIsDrawnOneWayOnly(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->display([$this->bar(1), $this->bar(1)]);
    }

    public function testACurveTemplateAppliesToTheWholeChartOnly(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new SeriesDisplay(1, DisplayTypeEnum::Template, CurveInterpolationEnum::Natural);
    }

    public function testASavedGraphOnlySaysHowItsOwnMetricsAreDrawn(): void
    {
        $this->expectException(InvalidArgumentException::class);

        SavedGraph::create(1, 'Latency', [1, 2], null, $this->display([$this->bar(3)]), new \DateTimeImmutable());
    }

    public function testChangingTheMetricsDropsTheWaysOfDrawingTheOnesRemoved(): void
    {
        $graph = SavedGraph::create(1, 'Latency', [1, 2], null, $this->display([$this->bar(1), $this->bar(2)]), new \DateTimeImmutable())
            ->withId(7);

        $changed = $graph->change('Latency', [2, 3], null, $graph->display, new \DateTimeImmutable());

        self::assertSame([2], $changed->display?->metricIds());
        self::assertSame(DisplayTypeEnum::StackedBar, $changed->display->type);
        self::assertSame(SamplingIntervalEnum::OneDay, $changed->display->barInterval);
        self::assertTrue($changed->display->showThresholds);
    }

    /**
     * @param list<SeriesDisplay> $series
     */
    private function display(array $series): GraphDisplay
    {
        return new GraphDisplay(
            SamplingIntervalEnum::OneHour,
            SamplingIntervalEnum::OneDay,
            SamplingAggregationEnum::Maximum,
            DisplayTypeEnum::StackedBar,
            CurveInterpolationEnum::Step,
            $series,
            showThresholds: true,
        );
    }

    private function bar(int $metricId): SeriesDisplay
    {
        return new SeriesDisplay($metricId, DisplayTypeEnum::Bar, CurveInterpolationEnum::Linear);
    }
}
