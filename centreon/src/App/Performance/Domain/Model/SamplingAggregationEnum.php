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
 * How the values of one time bucket are combined into one.
 */
enum SamplingAggregationEnum: string
{
    case Average = 'avg';
    case Minimum = 'min';
    case Maximum = 'max';

    /**
     * @param list<float> $values
     */
    public function aggregate(array $values): float
    {
        Assert::notEmpty($values);

        return match ($this) {
            self::Average => array_sum($values) / count($values),
            self::Minimum => min($values),
            self::Maximum => max($values),
        };
    }

    /**
     * The backing values, for the Choice constraints of the API input.
     *
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(static fn (self $case): string => $case->value, self::cases());
    }
}
