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

namespace App\Security\Domain\Exception;

use App\Security\Domain\Aggregate\AccessGroupLinkTypeEnum;
use App\Shared\Domain\Exception\AggregateNotFoundException;

final class AccessGroupLinkTargetNotFoundException extends AggregateNotFoundException
{
    /**
     * @param list<int> $ids
     */
    public static function forType(AccessGroupLinkTypeEnum $type, array $ids): self
    {
        [$criterion, $label] = match ($type) {
            AccessGroupLinkTypeEnum::Contact => ['contactIds', 'Contacts'],
            AccessGroupLinkTypeEnum::ContactGroup => ['contactGroupIds', 'Contact groups'],
            AccessGroupLinkTypeEnum::MenuAccess => ['menuAccessIds', 'Menu accesses'],
            AccessGroupLinkTypeEnum::ActionAccess => ['actionAccessIds', 'Action accesses'],
            AccessGroupLinkTypeEnum::ResourceAccess => ['resourceAccessIds', 'Resource accesses'],
        };

        return new self([$criterion => $ids], sprintf('%s not found: %s.', $label, implode(', ', $ids)));
    }
}
