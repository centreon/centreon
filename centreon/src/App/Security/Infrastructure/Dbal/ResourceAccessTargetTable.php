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

use App\MonitoringConfiguration\Domain\Aggregate\Media\MediaDirectory;
use App\Security\Domain\Aggregate\ResourceAccessTargetTypeEnum;

/**
 * Where a type of target is stored, and which rows it can lead to.
 */
final readonly class ResourceAccessTargetTable
{
    /**
     * @param string $name the relation table, whose `acl_res_id` column names the resource access
     * @param string $idColumn its column naming the target
     * @param string $condition the targets that exist for the user, aliased `t`
     * @param ?string $includesAllColumn the column of `acl_resources` telling that all of them are included
     */
    private function __construct(
        public string $name,
        public string $idColumn,
        public string $targetTable,
        public string $targetIdColumn,
        public string $targetNameColumn,
        public string $condition = '1 = 1',
        public ?string $includesAllColumn = null,
    ) {
    }

    public static function of(ResourceAccessTargetTypeEnum $type): self
    {
        // a host template is not a host
        $hosts = "t.host_register = '1'";

        return match ($type) {
            ResourceAccessTargetTypeEnum::Host => new self('acl_resources_host_relations', 'host_host_id', 'host', 'host_id', 'host_name', $hosts, 'all_hosts'),
            ResourceAccessTargetTypeEnum::HostGroup => new self('acl_resources_hg_relations', 'hg_hg_id', 'hostgroup', 'hg_id', 'hg_name', includesAllColumn: 'all_hostgroups'),
            ResourceAccessTargetTypeEnum::ExcludedHost => new self('acl_resources_hostex_relations', 'host_host_id', 'host', 'host_id', 'host_name', $hosts),
            ResourceAccessTargetTypeEnum::ServiceGroup => new self('acl_resources_sg_relations', 'sg_id', 'servicegroup', 'sg_id', 'sg_name', includesAllColumn: 'all_servicegroups'),
            ResourceAccessTargetTypeEnum::MetaService => new self('acl_resources_meta_relations', 'meta_id', 'meta_service', 'meta_id', 'meta_name'),
            ResourceAccessTargetTypeEnum::ImageFolder => new self('acl_resources_image_folder_relations', 'dir_id', 'view_img_dir', 'dir_id', 'dir_name', "t.dir_name NOT IN ('" . implode("', '", MediaDirectory::SYSTEM_NAMES) . "')", 'all_image_folders'),
            ResourceAccessTargetTypeEnum::Poller => new self('acl_resources_poller_relations', 'poller_id', 'nagios_server', 'id', 'name'),
            ResourceAccessTargetTypeEnum::HostCategory => new self('acl_resources_hc_relations', 'hc_id', 'hostcategories', 'hc_id', 'hc_name'),
            ResourceAccessTargetTypeEnum::ServiceCategory => new self('acl_resources_sc_relations', 'sc_id', 'service_categories', 'sc_id', 'sc_name'),
        };
    }
}
