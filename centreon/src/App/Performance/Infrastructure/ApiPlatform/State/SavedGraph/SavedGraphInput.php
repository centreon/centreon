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

namespace App\Performance\Infrastructure\ApiPlatform\State\SavedGraph;

use App\Performance\Domain\Model\GraphDisplay;
use App\Performance\Domain\Model\TimeWindow;
use App\Performance\Infrastructure\ApiPlatform\Resource\SavedGraph\SavedGraphCustomPeriod;
use App\Performance\Infrastructure\ApiPlatform\Resource\SavedGraph\SavedGraphResource;
use App\Performance\Infrastructure\ApiPlatform\State\QueryTimeWindow;
use Webmozart\Assert\Assert;

/**
 * What the constraints of SavedGraphResource already guarantee, in the types the domain asks for.
 */
final class SavedGraphInput
{
    /**
     * @return non-empty-list<int>
     */
    public static function metricIds(SavedGraphResource $resource): array
    {
        // a JSON object with numeric keys arrives as a keyed array: only its values make the list
        $metricIds = array_values($resource->metricIds);
        Assert::notEmpty($metricIds);
        Assert::allPositiveInteger($metricIds);

        return $metricIds;
    }

    /**
     * The display as sent: it may only say how metrics of the graph are drawn.
     *
     * @param non-empty-list<int> $metricIds the metrics of the graph once saved
     */
    public static function display(SavedGraphResource $resource, array $metricIds): ?GraphDisplay
    {
        $display = $resource->display?->toModel();
        foreach ($display instanceof GraphDisplay ? $display->series : [] as $position => $series) {
            if (! in_array($series->metricId, $metricIds, true)) {
                throw QueryTimeWindow::invalid(
                    "display.series[{$position}].metricId",
                    'This metric is not one of the metrics of the graph.',
                );
            }
        }

        return $display;
    }

    /**
     * The period the graph shows: relative or a fixed range, never both.
     *
     * On a change, the graph received is the stored one merged with the patch, so it may hold the stored period of
     * one kind and the new one of the other: the kind the patch sends replaces the other. A patch sending both, as
     * when one of them is null, is taken as it is.
     *
     * @param list<string>|null $patchedKeys the keys of a patch; null on a creation, where everything is sent
     *
     * @return array{?string, ?TimeWindow}
     */
    public static function period(SavedGraphResource $resource, ?array $patchedKeys = null): array
    {
        $timePeriod = $resource->timePeriod;
        $customPeriod = $resource->customPeriod;

        if ($patchedKeys !== null) {
            $isTimePeriodSent = in_array('time_period', $patchedKeys, true);
            $isCustomPeriodSent = in_array('custom_period', $patchedKeys, true);
            if ($isTimePeriodSent && ! $isCustomPeriodSent && $timePeriod !== null) {
                $customPeriod = null;
            }
            if ($isCustomPeriodSent && ! $isTimePeriodSent && $customPeriod instanceof SavedGraphCustomPeriod) {
                $timePeriod = null;
            }
        }

        if ($timePeriod !== null && $customPeriod instanceof SavedGraphCustomPeriod) {
            throw QueryTimeWindow::invalid(
                'customPeriod',
                'A saved graph shows a relative period or a range of dates, not both: one of them must be null.',
            );
        }

        return [$timePeriod, self::customPeriod($customPeriod)];
    }

    private static function customPeriod(?SavedGraphCustomPeriod $period): ?TimeWindow
    {
        if (! $period instanceof SavedGraphCustomPeriod) {
            return null;
        }
        // Guaranteed by the constraints of SavedGraphCustomPeriod.
        Assert::string($period->start);
        Assert::string($period->end);

        try {
            $start = new \DateTimeImmutable($period->start);
        } catch (\Exception) {
            throw QueryTimeWindow::invalid('customPeriod.start', 'The start is not a valid date and time.');
        }
        try {
            $end = new \DateTimeImmutable($period->end);
        } catch (\Exception) {
            throw QueryTimeWindow::invalid('customPeriod.end', 'The end is not a valid date and time.');
        }

        try {
            return new TimeWindow($start, $end);
        } catch (\InvalidArgumentException $exception) {
            throw QueryTimeWindow::invalid('customPeriod.end', $exception->getMessage());
        }
    }
}
