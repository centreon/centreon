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

namespace App\Performance\Domain\Exception;

/**
 * A stored graph whose row cannot be read any more: its id and the reason, chained, tell which one and why. The
 * repository throws it without logging; the caller, which decides what the user gets, logs it.
 */
final class UnreadableSavedGraphException extends \RuntimeException
{
    public function __construct(public readonly int $savedGraphId, \Throwable $previous)
    {
        parent::__construct(sprintf('The saved graph %d cannot be read.', $savedGraphId), 0, $previous);
    }
}
