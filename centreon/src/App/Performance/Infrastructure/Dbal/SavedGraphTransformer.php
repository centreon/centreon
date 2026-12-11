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

namespace App\Performance\Infrastructure\Dbal;

use App\Performance\Domain\Model\CurveInterpolationEnum;
use App\Performance\Domain\Model\DisplayTypeEnum;
use App\Performance\Domain\Model\GraphDisplay;
use App\Performance\Domain\Model\SamplingAggregationEnum;
use App\Performance\Domain\Model\SamplingIntervalEnum;
use App\Performance\Domain\Model\SavedGraph;
use App\Performance\Domain\Model\SeriesDisplay;
use App\Performance\Domain\Model\TimeWindow;
use App\Shared\Infrastructure\TransformerInterface;
use Webmozart\Assert\Assert;

/**
 * A row of performance_saved_graph as a saved graph. A row that cannot be read, in any of its columns, throws: the
 * graph is unreadable as a whole. In the display, bar_interval and show_thresholds may be absent, as in a display
 * stored without them: they default to Auto bars and hidden thresholds.
 *
 * @implements TransformerInterface<array<string, mixed>, SavedGraph>
 */
final readonly class SavedGraphTransformer implements TransformerInterface
{
    /**
     * @param array<string, mixed> $from
     *
     * @throws \JsonException|\InvalidArgumentException|\ValueError when the row cannot be read
     */
    public function transform(mixed $from): SavedGraph
    {
        Assert::numeric($from['id'] ?? null);
        Assert::numeric($from['contact_id'] ?? null);
        Assert::string($from['name'] ?? null);
        Assert::string($from['metric_ids'] ?? null);
        $timePeriod = $from['time_period'] ?? null;
        Assert::nullOrString($timePeriod);
        $display = $from['display'] ?? null;
        Assert::nullOrString($display);
        Assert::numeric($from['created_at'] ?? null);
        Assert::numeric($from['updated_at'] ?? null);

        $metricIds = json_decode($from['metric_ids'], true, 2, JSON_THROW_ON_ERROR);
        Assert::isList($metricIds);
        Assert::allInteger($metricIds);

        return new SavedGraph(
            id: (int) $from['id'],
            ownerId: (int) $from['contact_id'],
            name: $from['name'],
            metricIds: $metricIds,
            timePeriod: $timePeriod,
            createdAt: new \DateTimeImmutable('@' . $from['created_at']),
            updatedAt: new \DateTimeImmutable('@' . $from['updated_at']),
            // a stored display that still names a metric the graph no longer has is read without it, not refused
            display: $display === null ? null : $this->display($display)->keepingSeriesOf($metricIds),
            customPeriod: $this->customPeriod($from['period_start'] ?? null, $from['period_end'] ?? null),
        );
    }

    private function display(string $json): GraphDisplay
    {
        // depth 4: the display, its series, one series, and its values
        $stored = json_decode($json, true, 4, JSON_THROW_ON_ERROR);
        Assert::isArray($stored);
        Assert::isList($stored['series'] ?? null);
        Assert::string($stored['interval'] ?? null);
        Assert::string($stored['aggregation'] ?? null);
        Assert::string($stored['type'] ?? null);
        Assert::string($stored['curve'] ?? null);
        $barInterval = $stored['bar_interval'] ?? SamplingIntervalEnum::Auto->value;
        Assert::string($barInterval);
        $showThresholds = $stored['show_thresholds'] ?? false;
        Assert::boolean($showThresholds);

        $series = [];
        foreach ($stored['series'] as $oneSeries) {
            Assert::isArray($oneSeries);
            Assert::integer($oneSeries['metric_id'] ?? null);
            Assert::string($oneSeries['type'] ?? null);
            Assert::string($oneSeries['curve'] ?? null);
            $series[] = new SeriesDisplay(
                $oneSeries['metric_id'],
                DisplayTypeEnum::from($oneSeries['type']),
                CurveInterpolationEnum::from($oneSeries['curve']),
            );
        }

        return new GraphDisplay(
            SamplingIntervalEnum::from($stored['interval']),
            SamplingIntervalEnum::from($barInterval),
            SamplingAggregationEnum::from($stored['aggregation']),
            DisplayTypeEnum::from($stored['type']),
            CurveInterpolationEnum::from($stored['curve']),
            $series,
            $showThresholds,
        );
    }

    /**
     * The range of dates the graph shows, when it was saved on one.
     */
    private function customPeriod(mixed $start, mixed $end): ?TimeWindow
    {
        if ($start === null && $end === null) {
            return null;
        }
        Assert::numeric($start);
        Assert::numeric($end);

        return new TimeWindow(
            new \DateTimeImmutable('@' . (int) $start),
            new \DateTimeImmutable('@' . (int) $end),
        );
    }
}
