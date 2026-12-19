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
 * The metric a curve styles, matched case-insensitively. The graphs read it as a regular expression in which each
 * "*" stands for any run of characters. Trimmed, without markup nor control characters. Bounds follow the
 * `giv_components_template.ds_name` column.
 */
final readonly class GraphCurveMetricName
{
    public const MIN_LENGTH = 1;
    public const MAX_LENGTH = 200;
    public const WILDCARD = '*';

    public function __construct(
        public string $value,
    ) {
        Assert::lengthBetween($value, self::MIN_LENGTH, self::MAX_LENGTH);
        Assert::same(trim($value), $value, 'The metric name must not start or end with a blank.');
        Assert::notRegex($value, GraphCurveName::FORBIDDEN_CHARACTERS_PATTERN, 'The metric name must not contain "<", ">" nor control characters.');
    }

    /**
     * The regular expression the graphs match metric names against (centreonGraphNg::getCurveDsConfig()).
     */
    public static function graphPattern(string $value): string
    {
        return str_replace(self::WILDCARD, '.*', '/^' . str_replace('/', '\\/', $value) . '$/i');
    }

    /**
     * Whether the graphs can compile the pattern they build from this name. Legacy never checked it, so stored names
     * may fail; only a name being written must pass.
     */
    public static function isReadableByTheGraphs(string $value): bool
    {
        // preg_match() warns about a pattern it cannot compile: that warning is the expected answer here.
        set_error_handler(static fn (): bool => true);
        try {
            return preg_match(self::graphPattern($value), '') !== false;
        } finally {
            restore_error_handler();
        }
    }
}
