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

use App\Security\Domain\Aggregate\AccessGroupId;
use App\Security\Domain\Aggregate\DatasetFilter;
use App\Security\Domain\Aggregate\DatasetFilterId;
use App\Security\Domain\Aggregate\DatasetId;
use App\Shared\Infrastructure\TransformerInterface;

/**
 * @phpstan-import-type FilterRowTypeAlias from DbalDatasetRepository
 *
 * @implements TransformerInterface<FilterRowTypeAlias,DatasetFilter>
 */
final readonly class DatasetFilterTransformer implements TransformerInterface
{
    /**
     * @param FilterRowTypeAlias $from
     */
    public function transform(mixed $from): DatasetFilter
    {
        return new DatasetFilter(
            id: new DatasetFilterId((int) $from['id']),
            datasetId: new DatasetId((int) $from['acl_resource_id']),
            datasetName: $from['acl_res_name'],
            ruleId: new AccessGroupId((int) $from['acl_group_id']),
            type: $from['type'],
            resourceIds: $from['resource_ids'],
            parentId: $from['parent_id'] === null ? null : new DatasetFilterId((int) $from['parent_id']),
        );
    }
}
