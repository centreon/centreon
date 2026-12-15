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

namespace App\MonitoringConfiguration\Domain\Aggregate\GraphCurve;

use Webmozart\Assert\Assert;

/**
 * The label shown for the curve instead of the metric name. Trimmed, without markup nor control characters.
 * Bounds follow the `giv_components_template.ds_legend` column.
 */
final readonly class GraphCurveLegend
{
    public const MIN_LENGTH = 1;
    public const MAX_LENGTH = 200;

    public function __construct(
        public string $value,
    ) {
        Assert::lengthBetween($value, self::MIN_LENGTH, self::MAX_LENGTH);
        Assert::same(trim($value), $value, 'The legend must not start or end with a blank.');
        Assert::notRegex($value, GraphCurveName::FORBIDDEN_CHARACTERS_PATTERN, 'The legend must not contain "<", ">" nor control characters.');
    }
}
