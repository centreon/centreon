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

namespace Tests\App\Security\Infrastructure\Dbal;

use App\Security\Infrastructure\Dbal\DatasetFilterTransformer;
use PHPUnit\Framework\TestCase;

final class DatasetFilterTransformerTest extends TestCase
{
    public function testItMapsEveryColumn(): void
    {
        $filter = (new DatasetFilterTransformer())->transform([
            'id' => '8',
            'acl_resource_id' => '21',
            'acl_res_name' => 'dataset_for_rule_5_2',
            'acl_group_id' => '5',
            'type' => 'servicegroup',
            'resource_ids' => '3,4',
            'parent_id' => '6',
        ]);

        self::assertSame(
            [8, 21, 'dataset_for_rule_5_2', 5, 'servicegroup', '3,4', 6],
            [$filter->id->value, $filter->datasetId->value, $filter->datasetName, $filter->ruleId->value, $filter->type, $filter->resourceIds, $filter->parentId?->value],
        );
    }

    public function testUnsetColumnsStayUnset(): void
    {
        $filter = (new DatasetFilterTransformer())->transform([
            'id' => 8,
            'acl_resource_id' => 21,
            'acl_res_name' => null,
            'acl_group_id' => 5,
            'type' => null,
            'resource_ids' => null,
            'parent_id' => null,
        ]);

        self::assertSame([null, null, null, null], [$filter->datasetName, $filter->type, $filter->resourceIds, $filter->parentId]);
    }
}
