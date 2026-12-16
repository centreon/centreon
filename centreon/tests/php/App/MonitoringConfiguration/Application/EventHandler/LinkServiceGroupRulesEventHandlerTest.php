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

namespace Tests\App\MonitoringConfiguration\Application\EventHandler;

use App\MonitoringConfiguration\Application\EventHandler\LinkServiceGroupRulesEventHandler;
use App\MonitoringConfiguration\Application\Service\ServiceGroupRulesLinker;
use App\Security\Domain\Aggregate\DatasetFilter;
use PHPUnit\Framework\TestCase;
use Tests\App\MonitoringConfiguration\Domain\Event\ServiceGroupEvents;
use Tests\App\Security\Infrastructure\Double\FakeDatasetRepository;

final class LinkServiceGroupRulesEventHandlerTest extends TestCase
{
    public function testOnCloudACreatedGroupJoinsTheDatasetsOfItsRules(): void
    {
        $datasets = new FakeDatasetRepository();
        $datasetId = $datasets->seedDataset(20, 'dataset_for_rule_20_1');
        $filterId = $datasets->seedFilter($datasetId, DatasetFilter::SERVICE_GROUP_TYPE, '3');
        $handler = new LinkServiceGroupRulesEventHandler(new ServiceGroupRulesLinker($datasets, isCloudPlatform: true));

        $handler(ServiceGroupEvents::created(id: 12, ruleIds: [20, 21]));

        self::assertSame([[$datasetId, 12], [$datasetId + 1, 12]], $datasets->serviceGroupLinks);
        self::assertSame('3,12', $datasets->filters[$filterId]['resourceIds']);
        self::assertSame(['name' => 'dataset_for_rule_21_1', 'ruleId' => 21], $datasets->datasets[$datasetId + 1]);
        self::assertSame(0, $datasets->serviceGroupFilterReads);
    }

    public function testOnPremiseNothingIsWritten(): void
    {
        $datasets = new FakeDatasetRepository();
        $handler = new LinkServiceGroupRulesEventHandler(new ServiceGroupRulesLinker($datasets, isCloudPlatform: false));

        $handler(ServiceGroupEvents::created(ruleIds: [20]));

        self::assertSame([[], [], []], [$datasets->datasets, $datasets->filters, $datasets->serviceGroupLinks]);
    }

    public function testOnCloudAnUpdateGivingRulesMovesTheGroupToTheirDatasets(): void
    {
        $datasets = new FakeDatasetRepository();
        $oldDatasetId = $datasets->seedDataset(30, 'dataset_for_rule_30_1');
        $datasets->serviceGroupLinks[] = [$oldDatasetId, 12];
        $datasetId = $datasets->seedDataset(20, 'dataset_for_rule_20_1');
        $datasets->seedFilter($datasetId, DatasetFilter::SERVICE_GROUP_TYPE, '3');
        $handler = new LinkServiceGroupRulesEventHandler(new ServiceGroupRulesLinker($datasets, isCloudPlatform: true));

        $handler(ServiceGroupEvents::updated(id: 12, ruleIds: [20], newRuleIds: [20]));

        self::assertSame([[$datasetId, 12]], $datasets->serviceGroupLinks);
    }

    public function testOnCloudAnUpdateKeepingTheRulesLeavesTheDatasetsAlone(): void
    {
        $datasets = new FakeDatasetRepository();
        $datasetId = $datasets->seedDataset(30, 'dataset_for_rule_30_1');
        $datasets->serviceGroupLinks[] = [$datasetId, 12];
        $handler = new LinkServiceGroupRulesEventHandler(new ServiceGroupRulesLinker($datasets, isCloudPlatform: true));

        $handler(ServiceGroupEvents::updated(id: 12, ruleIds: [30], newRuleIds: null));

        self::assertSame([[$datasetId, 12]], $datasets->serviceGroupLinks);
        self::assertCount(1, $datasets->datasets);
    }

    public function testOnCloudACopyReplacesItsLinksWithTheDatasetsOfTheRulesOfItsSource(): void
    {
        $datasets = new FakeDatasetRepository();
        $copiedDatasetId = $datasets->seedDataset(30, 'not a rule dataset');
        $datasets->serviceGroupLinks[] = [$copiedDatasetId, 13];
        $datasetId = $datasets->seedDataset(20, 'dataset_for_rule_20_1');
        $filterId = $datasets->seedFilter($datasetId, DatasetFilter::SERVICE_GROUP_TYPE, '12');
        $handler = new LinkServiceGroupRulesEventHandler(new ServiceGroupRulesLinker($datasets, isCloudPlatform: true));

        $handler(ServiceGroupEvents::duplicated(id: 13, sourceId: 12, ruleIds: [20]));

        self::assertSame([[$datasetId, 13]], $datasets->serviceGroupLinks);
        self::assertSame('12,13', $datasets->filters[$filterId]['resourceIds']);
    }

    public function testOnPremiseACopyKeepsItsLinks(): void
    {
        $datasets = new FakeDatasetRepository();
        $datasets->serviceGroupLinks[] = [40, 13];
        $handler = new LinkServiceGroupRulesEventHandler(new ServiceGroupRulesLinker($datasets, isCloudPlatform: false));

        $handler(ServiceGroupEvents::duplicated(id: 13));

        self::assertSame([[40, 13]], $datasets->serviceGroupLinks);
    }

    public function testOnCloudACopyOfASourceWithoutRuleKeepsItsLinks(): void
    {
        $datasets = new FakeDatasetRepository();
        $datasets->serviceGroupLinks[] = [40, 13];
        $handler = new LinkServiceGroupRulesEventHandler(new ServiceGroupRulesLinker($datasets, isCloudPlatform: true));

        $handler(ServiceGroupEvents::duplicated(id: 13));

        self::assertSame([[40, 13]], $datasets->serviceGroupLinks);
    }
}
