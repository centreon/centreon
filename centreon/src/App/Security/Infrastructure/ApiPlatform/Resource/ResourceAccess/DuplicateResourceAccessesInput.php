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

namespace App\Security\Infrastructure\ApiPlatform\Resource\ResourceAccess;

use App\Security\Application\Command\DuplicateResourceAccessesCommand;
use App\Shared\Infrastructure\Validator\Constraints\IdList;
use Symfony\Component\Validator\Constraints as Assert;

final readonly class DuplicateResourceAccessesInput
{
    private const MAX_RESOURCE_ACCESSES = 100;

    /**
     * @param list<int> $ids
     */
    public function __construct(
        #[Assert\NotBlank(message: 'IDs array cannot be empty')]
        #[IdList]
        #[Assert\Count(max: self::MAX_RESOURCE_ACCESSES)]
        public array $ids = [],
        #[Assert\Range(min: 1, max: DuplicateResourceAccessesCommand::MAX_COPIES)]
        public int $nbDuplicates = 1,
    ) {
    }
}
