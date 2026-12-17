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

namespace App\MonitoringConfiguration\Domain\Aggregate\GraphTemplate;

use Webmozart\Assert\Assert;

/**
 * Raw value, never trimmed nor rewritten: stored names are read as they are, once decoded from the HTML encoding
 * legacy applied. Bounds follow the `giv_graphs_template.name` column.
 */
final readonly class GraphTemplateName
{
    public const MIN_LENGTH = 1;
    public const MAX_LENGTH = 200;

    /**
     * Angle brackets and ASCII control characters, refused in a name written through the API: legacy pages print the
     * names as they are.
     */
    public const FORBIDDEN_CHARACTERS_PATTERN = '/[<>\x00-\x1F\x7F]/';

    public function __construct(
        public string $value,
    ) {
        Assert::lengthBetween($value, self::MIN_LENGTH, self::MAX_LENGTH);
    }

    /**
     * Whether the name holds a character a name written through the API may not: only a name legacy stored can.
     */
    public function hasForbiddenCharacters(): bool
    {
        return preg_match(self::FORBIDDEN_CHARACTERS_PATTERN, $this->value) === 1;
    }

    /**
     * The name of the nth copy of a template, as legacy builds it.
     */
    public static function copyName(self $original, int $copyNumber): string
    {
        Assert::positiveInteger($copyNumber);

        return $original->value . '_' . $copyNumber;
    }
}
