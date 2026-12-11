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
 * How a series is drawn.
 */
enum DisplayTypeEnum: string
{
    /** As its curve template says: a line, filled or stacked or not. Only for the whole chart. */
    case Template = 'template';

    case Line = 'line';
    case Area = 'area';
    case Bar = 'bar';
    case StackedBar = 'stacked-bar';

    /**
     * The backing values, for the Choice constraints of the API input.
     *
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(static fn (self $case): string => $case->value, self::cases());
    }

    /**
     * The ways of drawing one curve: Template is for the whole chart only.
     *
     * @return list<string>
     */
    public static function seriesValues(): array
    {
        return array_values(array_diff(self::values(), [self::Template->value]));
    }
}
