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

use App\Security\Domain\Aggregate\AccessGroupLinkTypeEnum;

/**
 * Where a type of link is stored, and which rows it can lead to.
 */
final readonly class AccessGroupLinkTable
{
    /**
     * @param string $name the relation table, whose `acl_group_id` column names the group
     * @param string $idColumn its column naming the target
     * @param string $targetCondition the targets that exist for the user, aliased `t`
     */
    private function __construct(
        public string $name,
        public string $idColumn,
        public string $targetTable,
        public string $targetIdColumn,
        public string $targetNameColumn,
        public string $targetCondition = '1 = 1',
    ) {
    }

    public static function of(AccessGroupLinkTypeEnum $type): self
    {
        return match ($type) {
            AccessGroupLinkTypeEnum::Contact => new self(
                name: 'acl_group_contacts_relations',
                idColumn: 'contact_contact_id',
                targetTable: 'contact',
                targetIdColumn: 'contact_id',
                targetNameColumn: 'contact_name',
                // a contact template is not a user
                targetCondition: 't.contact_register = 1',
            ),
            AccessGroupLinkTypeEnum::ContactGroup => new self(
                name: 'acl_group_contactgroups_relations',
                idColumn: 'cg_cg_id',
                targetTable: 'contactgroup',
                targetIdColumn: 'cg_id',
                targetNameColumn: 'cg_name',
            ),
            AccessGroupLinkTypeEnum::MenuAccess => new self(
                name: 'acl_group_topology_relations',
                idColumn: 'acl_topology_id',
                targetTable: 'acl_topology',
                targetIdColumn: 'acl_topo_id',
                targetNameColumn: 'acl_topo_name',
            ),
            AccessGroupLinkTypeEnum::ActionAccess => new self(
                name: 'acl_group_actions_relations',
                idColumn: 'acl_action_id',
                targetTable: 'acl_actions',
                targetIdColumn: 'acl_action_id',
                targetNameColumn: 'acl_action_name',
            ),
            AccessGroupLinkTypeEnum::ResourceAccess => new self(
                name: 'acl_res_group_relations',
                idColumn: 'acl_res_id',
                targetTable: 'acl_resources',
                targetIdColumn: 'acl_res_id',
                targetNameColumn: 'acl_res_name',
                // a locked one is managed by Centreon, not by the user
                targetCondition: 't.locked = 0',
            ),
        };
    }
}
