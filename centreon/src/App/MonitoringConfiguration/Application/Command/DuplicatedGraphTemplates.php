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

namespace App\MonitoringConfiguration\Application\Command;

use App\MonitoringConfiguration\Domain\Aggregate\GraphTemplate\GraphTemplate;
use App\Shared\Domain\Collection;

/**
 * The outcome of a duplication, one entry per requested template.
 */
final readonly class DuplicatedGraphTemplates
{
    /**
     * @param Collection<GraphTemplate> $copies the copies made, in the order of the requested templates
     * @param list<int> $missingIds the requested templates that do not exist
     * @param list<int> $nameTooLongIds the requested templates whose copy name would exceed the maximum length: none
     *                                  of their copies is made
     * @param list<int> $forbiddenCharacterIds the requested templates whose name holds a character a name written
     *                                         through the API may not: none of their copies is made
     */
    public function __construct(
        public Collection $copies,
        public array $missingIds = [],
        public array $nameTooLongIds = [],
        public array $forbiddenCharacterIds = [],
    ) {
    }
}
