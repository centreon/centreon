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

namespace App\Security\Domain\Aggregate;

use Webmozart\Assert\Assert;

/**
 * Raw value, never rewritten: spaces are kept. Bounds follow the `acl_resources.acl_res_name` column.
 */
final readonly class ResourceAccessName
{
    public const MAX_LENGTH = 255;

    /**
     * Angle brackets, ASCII control characters and HTML entities, refused in a text written through the API: legacy
     * pages print some texts as they are, and decode others.
     */
    public const FORBIDDEN_CHARACTERS_PATTERN = '/[<>\x00-\x1F\x7F]|&(?:#\d+|#[xX][\da-fA-F]+|[a-zA-Z][a-zA-Z\d]*);/';

    public function __construct(
        public string $value,
    ) {
        Assert::lengthBetween($value, 1, self::MAX_LENGTH);
    }

    /**
     * The name of the nth copy of a resource access, as legacy builds it.
     */
    public static function copyName(self $original, int $copyNumber): string
    {
        Assert::positiveInteger($copyNumber);

        return $original->value . '_' . $copyNumber;
    }
}
