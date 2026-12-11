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

namespace App\Performance\Domain\Model;

/**
 * The width of the time buckets a chart is resampled to.
 */
enum SamplingIntervalEnum: string
{
    /** The resolution rrdtool returns for the time window. */
    case Auto = 'auto';

    case FiveMinutes = '5m';
    case FifteenMinutes = '15m';
    case ThirtyMinutes = '30m';
    case OneHour = '1h';
    case ThreeHours = '3h';
    case SixHours = '6h';
    case TwelveHours = '12h';
    case OneDay = '1d';
    case OneWeek = '1w';

    /** Every value, for the constraints of the API. */
    public const VALUES = ['auto', '5m', '15m', '30m', '1h', '3h', '6h', '12h', '1d', '1w'];

    /**
     * The nominal length of a bucket: a day or a week across a daylight saving change is an hour shorter or longer.
     *
     * @return positive-int|null null for Auto
     */
    public function seconds(): ?int
    {
        return match ($this) {
            self::Auto => null,
            self::FiveMinutes => 300,
            self::FifteenMinutes => 900,
            self::ThirtyMinutes => 1800,
            self::OneHour => 3600,
            self::ThreeHours => 10800,
            self::SixHours => 21600,
            self::TwelveHours => 43200,
            self::OneDay => 86400,
            self::OneWeek => 604800,
        };
    }

    /**
     * Whether the buckets start at local midnight, and every few hours after it, rather than at multiples of their
     * length since the epoch: 3 hours from midnight in the user's time zone, not from midnight UTC.
     */
    public function alignsOnLocalDay(): bool
    {
        return in_array($this, [self::ThreeHours, self::SixHours, self::TwelveHours, self::OneDay, self::OneWeek], true);
    }
}
