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

namespace App\ActivityLogging\Domain\Aggregate;

use Webmozart\Assert\Assert;

/**
 * One field of a log as listed in its changes; an empty value is absent.
 */
final readonly class FieldChange
{
    public ?string $before;

    public ?string $after;

    public function __construct(
        public string $field,
        ?string $before,
        ?string $after,
    ) {
        Assert::stringNotEmpty($field);
        $this->before = $before === '' ? null : $before;
        $this->after = $after === '' ? null : $after;
    }
}
