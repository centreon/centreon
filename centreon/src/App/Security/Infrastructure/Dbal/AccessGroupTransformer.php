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

namespace App\Security\Infrastructure\Dbal;

use App\Security\Domain\Aggregate\AccessGroup;
use App\Security\Domain\Aggregate\AccessGroupId;
use App\Security\Domain\Aggregate\AccessGroupLinks;
use App\Security\Domain\Aggregate\AccessGroupName;
use App\Shared\Infrastructure\TransformerInterface;

/**
 * @phpstan-import-type RowTypeAlias from DbalAccessGroupConfigurationRepository
 *
 * @implements TransformerInterface<RowTypeAlias, AccessGroup>
 */
final readonly class AccessGroupTransformer implements TransformerInterface
{
    /**
     * @param RowTypeAlias $from
     */
    public function transform(mixed $from): AccessGroup
    {
        return new AccessGroup(
            id: new AccessGroupId((int) $from['acl_group_id']),
            name: new AccessGroupName(LegacyText::decode($from['acl_group_name'])),
            alias: LegacyText::decode((string) $from['acl_group_alias']),
            isActivated: $from['acl_group_activate'] === '1',
            links: new AccessGroupLinks($from['links']),
        );
    }
}
