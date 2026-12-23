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

use ApiPlatform\Metadata\ApiProperty;
use App\Security\Domain\Aggregate\ResourceAccessTargetTypeEnum;

/**
 * A row of the listing: how many access groups the resource access is linked to, not which ones.
 */
final class ResourceAccessListItemOutput
{
    /**
     * @param list<ResourceAccessTargetTypeEnum> $includesAll
     */
    public function __construct(
        #[ApiProperty(identifier: true)]
        public int $id,
        public string $name,
        public string $description,
        public bool $activated,
        public int $accessGroupsCount,
        #[ApiProperty(description: 'The types of targets it opens as a whole, those created later included')]
        public array $includesAll,
    ) {
    }
}
