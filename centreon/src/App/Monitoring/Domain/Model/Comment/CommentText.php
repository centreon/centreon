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

namespace App\Monitoring\Domain\Model\Comment;

use Webmozart\Assert\Assert;

/**
 * The text of a comment a user adds. It travels to the engine as the last field of a one-line external command:
 * a line break or any other control character would end the command early, or smuggle another one in after it.
 */
final readonly class CommentText
{
    public const MAX_LENGTH = 4096;

    /** Any control character, line breaks and tabulations included. */
    public const CONTROL_CHARACTERS_PATTERN = '/\p{Cc}/u';

    public string $value;

    public function __construct(string $value)
    {
        $value = trim($value);
        Assert::stringNotEmpty($value);
        Assert::maxLength($value, self::MAX_LENGTH);
        Assert::true(self::isSingleLine($value), 'A comment must hold on one line.');

        $this->value = $value;
    }

    /**
     * Whether a value holds no control character. Fails closed: a value that is not valid UTF-8, which the pattern
     * cannot be matched against, does not pass.
     */
    public static function isSingleLine(string $value): bool
    {
        return mb_check_encoding($value, 'UTF-8') && preg_match(self::CONTROL_CHARACTERS_PATTERN, $value) === 0;
    }
}
