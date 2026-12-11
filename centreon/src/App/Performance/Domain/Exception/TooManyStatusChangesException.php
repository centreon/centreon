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
 * The services changed state more often over the window than one response may hold. The request is refused rather
 * than cut short: a truncated history would draw the last state as lasting until the end of the window.
 */
final class TooManyStatusChangesException extends \RuntimeException
{
    public function __construct(int $limit)
    {
        parent::__construct(sprintf('More than %d status changes in this period: choose a shorter period or fewer services.', $limit));
    }
}
