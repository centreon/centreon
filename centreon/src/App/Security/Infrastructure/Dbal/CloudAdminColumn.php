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

use Doctrine\DBAL\Query\QueryBuilder;

/**
 * Whether a user is a Cloud administrator, as {@see DbalCredentialRepository} decides it for the authenticated user:
 * on a Cloud platform, a member of the enabled customer administrators' access group, directly or through a contact
 * group.
 */
final readonly class CloudAdminColumn
{
    /**
     * Adds the `is_cloud_admin` column, 1 or 0, for the user whose id the given column holds.
     */
    public static function addTo(QueryBuilder $queryBuilder, string $userIdColumn, bool $isCloudPlatform): QueryBuilder
    {
        if (! $isCloudPlatform) {
            return $queryBuilder->addSelect('0 AS is_cloud_admin');
        }

        return $queryBuilder
            ->addSelect(
                <<<SQL
                    EXISTS (
                        SELECT 1
                        FROM `acl_groups` ag
                        WHERE ag.`acl_group_activate` = '1'
                            AND ag.`acl_group_name` = :cloudAdminAccessGroup
                            AND (
                                EXISTS (
                                    SELECT 1
                                    FROM `acl_group_contacts_relations` agcr
                                    WHERE agcr.`acl_group_id` = ag.`acl_group_id`
                                        AND agcr.`contact_contact_id` = {$userIdColumn}
                                )
                                OR EXISTS (
                                    SELECT 1
                                    FROM `acl_group_contactgroups_relations` agcgr
                                    INNER JOIN `contactgroup_contact_relation` cgcr
                                        ON cgcr.`contactgroup_cg_id` = agcgr.`cg_cg_id`
                                    WHERE agcgr.`acl_group_id` = ag.`acl_group_id`
                                        AND cgcr.`contact_contact_id` = {$userIdColumn}
                                )
                            )
                    ) AS is_cloud_admin
                    SQL
            )
            ->setParameter('cloudAdminAccessGroup', DbalCredentialRepository::CUSTOMER_ADMIN_ACCESS_GROUP_NAME);
    }
}
