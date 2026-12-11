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

namespace App\Performance\Infrastructure\ApiPlatform\Resource\SavedGraph;

use ApiPlatform\Metadata\ApiProperty;
use App\Performance\Domain\Model\CurveInterpolationEnum;
use App\Performance\Domain\Model\DisplayTypeEnum;
use App\Performance\Domain\Model\GraphDisplay;
use App\Performance\Domain\Model\SamplingAggregationEnum;
use App\Performance\Domain\Model\SamplingIntervalEnum;
use App\Performance\Domain\Model\SeriesDisplay;
use App\Performance\Domain\Repository\Criteria\MetricCatalogCriteria;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/**
 * How a saved graph is drawn. Sent as a whole: every key is required except bar_interval and show_thresholds.
 * Its fields are nullable with a NotNull constraint so that a missing one is a 422 on its own path, not a
 * deserialization error.
 */
final class SavedGraphDisplay
{
    /**
     * @param list<SavedGraphSeriesDisplay>|null $series
     */
    public function __construct(
        #[ApiProperty(description: 'Width of the time buckets the series are resampled to')]
        #[Assert\NotNull]
        #[Assert\Choice(callback: [SamplingIntervalEnum::class, 'values'])]
        public ?string $interval = null,

        #[ApiProperty(description: 'Width of the time buckets the bar curves are resampled to; "auto", the default, leaves it to the client to fit the period')]
        #[Assert\Choice(callback: [SamplingIntervalEnum::class, 'values'])]
        public ?string $barInterval = null,

        #[ApiProperty(description: 'How the values of a bucket are combined')]
        #[Assert\NotNull]
        #[Assert\Choice(callback: [SamplingAggregationEnum::class, 'values'])]
        public ?string $aggregation = null,

        #[ApiProperty(description: 'How every metric is drawn, unless "series" says otherwise; "template" follows the curve templates')]
        #[Assert\NotNull]
        #[Assert\Choice(callback: [DisplayTypeEnum::class, 'values'])]
        public ?string $type = null,

        #[Assert\NotNull]
        #[Assert\Choice(callback: [CurveInterpolationEnum::class, 'values'])]
        public ?string $curve = null,

        // embedded as plain objects: without genId false, JSON-LD would give each one a generated @id
        #[ApiProperty(description: 'The metrics of the graph drawn another way, at most one entry per metric', genId: false)]
        #[Assert\NotNull]
        #[Assert\Count(max: MetricCatalogCriteria::MAX_IDS_PER_FILTER)]
        #[Assert\Valid]
        public ?array $series = null,

        #[ApiProperty(description: 'Whether the warning and critical thresholds are drawn; false when left out')]
        public ?bool $showThresholds = null,
    ) {
    }

    public static function fromModel(?GraphDisplay $display): ?self
    {
        if (! $display instanceof GraphDisplay) {
            return null;
        }

        return new self(
            interval: $display->interval->value,
            barInterval: $display->barInterval->value,
            aggregation: $display->aggregation->value,
            type: $display->type->value,
            curve: $display->curve->value,
            series: array_map(SavedGraphSeriesDisplay::fromModel(...), $display->series),
            showThresholds: $display->showThresholds,
        );
    }

    /**
     * Only once validated.
     */
    public function toModel(): GraphDisplay
    {
        return new GraphDisplay(
            SamplingIntervalEnum::from((string) $this->interval),
            // optional: a client that leaves it out gets bars at an interval fit for the period
            $this->barInterval === null ? SamplingIntervalEnum::Auto : SamplingIntervalEnum::from($this->barInterval),
            SamplingAggregationEnum::from((string) $this->aggregation),
            DisplayTypeEnum::from((string) $this->type),
            CurveInterpolationEnum::from((string) $this->curve),
            // a JSON object with numeric keys arrives as a keyed array: only its values make the list
            array_map(
                static fn (SavedGraphSeriesDisplay $series): SeriesDisplay => $series->toModel(),
                array_values($this->series ?? []),
            ),
            // optional: a client that leaves it out gets thresholds hidden
            $this->showThresholds ?? false,
        );
    }

    /**
     * Reported on the duplicate entry, so the client knows which one to fix; GraphDisplay asserts the same rule.
     */
    #[Assert\Callback]
    public function validateOneEntryPerMetric(ExecutionContextInterface $context): void
    {
        $seen = [];
        foreach (array_values($this->series ?? []) as $position => $series) {
            if (! $series instanceof SavedGraphSeriesDisplay) {
                continue;
            }
            if ($series->metricId === null) {
                continue;
            }
            if (isset($seen[$series->metricId])) {
                $context->buildViolation('A metric is drawn one way only.')
                    ->atPath("series[{$position}].metricId")
                    ->addViolation();
            }
            $seen[$series->metricId] = true;
        }
    }
}
