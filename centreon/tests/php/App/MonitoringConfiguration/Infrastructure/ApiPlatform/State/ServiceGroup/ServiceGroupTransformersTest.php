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

namespace Tests\App\MonitoringConfiguration\Infrastructure\ApiPlatform\State\ServiceGroup;

use App\MonitoringConfiguration\Domain\Aggregate\ServiceGroup\ServiceGroup;
use App\MonitoringConfiguration\Domain\Aggregate\ServiceGroup\ServiceGroupAlias;
use App\MonitoringConfiguration\Domain\Aggregate\ServiceGroup\ServiceGroupComment;
use App\MonitoringConfiguration\Domain\Aggregate\ServiceGroup\ServiceGroupId;
use App\MonitoringConfiguration\Domain\Aggregate\ServiceGroup\ServiceGroupName;
use App\MonitoringConfiguration\Infrastructure\ApiPlatform\State\ServiceGroup\ServiceGroupCollectionOutputTransformer;
use App\MonitoringConfiguration\Infrastructure\ApiPlatform\State\ServiceGroup\ServiceGroupResourceTransformer;
use PHPUnit\Framework\TestCase;

final class ServiceGroupTransformersTest extends TestCase
{
    public function testTheResourceCarriesTheOwnColumnsAndNoRelation(): void
    {
        $resource = (new ServiceGroupResourceTransformer())->transform($this->serviceGroup());

        self::assertSame(
            [4, 'web-sg', 'Web services', '48.85,2.35', 'Front web', false],
            [$resource->id, $resource->name, $resource->alias, $resource->geoCoords, $resource->comment, $resource->activated],
        );
        self::assertSame([], $resource->services);
        self::assertSame([], $resource->serviceTemplates);
        self::assertNull($resource->resourceAccessRules);
    }

    public function testAnUnsetAliasIsEmptyAndTheOtherUnsetColumnsStayNull(): void
    {
        $resource = (new ServiceGroupResourceTransformer())->transform(new ServiceGroup(new ServiceGroupId(4), new ServiceGroupName('web-sg')));

        self::assertSame(['', null, null, true], [$resource->alias, $resource->geoCoords, $resource->comment, $resource->activated]);
    }

    public function testTheListingItemCarriesTheIdNameAliasAndStatus(): void
    {
        $output = (new ServiceGroupCollectionOutputTransformer())->transform($this->serviceGroup());

        self::assertSame([4, 'web-sg', 'Web services', false], [$output->id, $output->name, $output->alias, $output->activated]);
    }

    public function testTheListingItemOfAGroupWithoutAliasHasAnEmptyAlias(): void
    {
        $output = (new ServiceGroupCollectionOutputTransformer())->transform(new ServiceGroup(new ServiceGroupId(4), new ServiceGroupName('web-sg')));

        self::assertSame('', $output->alias);
    }

    private function serviceGroup(): ServiceGroup
    {
        return new ServiceGroup(
            id: new ServiceGroupId(4),
            name: new ServiceGroupName('web-sg'),
            alias: new ServiceGroupAlias('Web services'),
            geoCoordinates: '48.85,2.35',
            comment: new ServiceGroupComment('Front web'),
            isActivated: false,
        );
    }
}
