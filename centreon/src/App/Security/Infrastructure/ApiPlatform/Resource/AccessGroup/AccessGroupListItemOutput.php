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

namespace App\Security\Infrastructure\ApiPlatform\Resource\AccessGroup;

use ApiPlatform\Metadata\ApiProperty;

/**
 * A row of the listing: how many entities the group is linked to, not which ones.
 */
final class AccessGroupListItemOutput
{
    public function __construct(
        #[ApiProperty(identifier: true)]
        public int $id,
        public string $name,
        public string $alias,
        public bool $activated,
        public int $contactsCount,
        public int $contactGroupsCount,
        public int $menuAccessesCount,
        public int $actionAccessesCount,
        public int $resourceAccessesCount,
        #[ApiProperty(description: 'How many rules of the identity providers give the group to the users who log in: they are deleted with it')]
        public int $identityProviderRulesCount,
    ) {
    }
}
