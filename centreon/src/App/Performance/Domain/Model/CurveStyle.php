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

use Webmozart\Assert\Assert;

/**
 * How a curve is drawn, as the curve templates (Monitoring > Performances > Curves) define it for a metric.
 */
final readonly class CurveStyle
{
    private const HEX_COLOR = '/^#[0-9A-Fa-f]{6}$/';

    /**
     * @param ?string $lineColor #RRGGBB, or null to let the chart pick one
     * @param ?string $areaColor #RRGGBB, or null when the curve is not filled
     * @param bool $inverted whether the curve is drawn upside down, below the axis
     * @param bool $stacked whether the curve is drawn on top of the stacked curves before it
     * @param ?int $order the position the template gives the curve among the others, if any
     * @param int<0, 100> $transparency percent of transparency of the filled area
     * @param ?string $legend the label the template gives the curve, instead of the metric name
     */
    public function __construct(
        public ?string $lineColor,
        public ?string $areaColor,
        public bool $filled,
        public bool $inverted,
        public bool $stacked,
        public ?int $order,
        public int $transparency,
        public ?string $legend,
    ) {
        Assert::nullOrRegex($lineColor, self::HEX_COLOR);
        Assert::nullOrRegex($areaColor, self::HEX_COLOR);
        Assert::range($transparency, 0, 100);
    }

    /**
     * Lets an adapter drop a malformed stored color instead of failing the whole curve.
     */
    public static function isHexColor(mixed $value): bool
    {
        return is_string($value) && preg_match(self::HEX_COLOR, $value) === 1;
    }
}
