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

namespace Tests\App\MonitoringConfiguration\Application\Service;

use App\MonitoringConfiguration\Application\Service\ServiceGroupRulesLinker;
use App\MonitoringConfiguration\Domain\Aggregate\ServiceGroup\ServiceGroupId;
use App\Security\Domain\Aggregate\AccessGroupId;
use App\Security\Domain\Aggregate\DatasetId;
use App\Shared\Domain\Collection;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\App\Security\Infrastructure\Double\FakeDatasetRepository;

final class ServiceGroupRulesLinkerTest extends TestCase
{
    private const GROUP_ID = 7;
    private const OTHER_GROUP_ID = 9;
    private const RULE_ID = 5;
    private const OTHER_RULE_ID = 6;

    private FakeDatasetRepository $datasets;

    protected function setUp(): void
    {
        $this->datasets = new FakeDatasetRepository();
    }

    public function testOnPremiseNothingIsWritten(): void
    {
        $datasetId = $this->datasets->seedDataset(self::RULE_ID, 'dataset_for_rule_5_1');
        $filterId = $this->datasets->seedFilter($datasetId, 'servicegroup', '3');
        $this->datasets->linkServiceGroup(new DatasetId($datasetId), new ServiceGroupId(self::GROUP_ID));
        $before = [$this->datasets->datasets, $this->datasets->filters, $this->datasets->serviceGroupLinks];

        $this->link([self::RULE_ID, self::OTHER_RULE_ID], isCloudPlatform: false);

        self::assertSame($before, [$this->datasets->datasets, $this->datasets->filters, $this->datasets->serviceGroupLinks]);
        self::assertSame('3', $this->datasets->filters[$filterId]['resourceIds']);
    }

    public function testTheGroupLeavesEveryDatasetAndTheFiltersOfTheRulesItLeaves(): void
    {
        $leftDatasetId = $this->datasets->seedDataset(self::OTHER_RULE_ID, 'dataset_for_rule_6_1');
        $leftFilterId = $this->datasets->seedFilter($leftDatasetId, 'servicegroup', '3,7,07');
        $keptDatasetId = $this->datasets->seedDataset(self::RULE_ID, 'dataset_for_rule_5_1');
        $this->datasets->seedFilter($keptDatasetId, 'servicegroup', '3');
        $this->datasets->serviceGroupLinks = [[$leftDatasetId, self::GROUP_ID], [$leftDatasetId, self::OTHER_GROUP_ID], [999, self::GROUP_ID]];

        $this->link([self::RULE_ID]);

        self::assertSame([[$leftDatasetId, self::OTHER_GROUP_ID], [$keptDatasetId, self::GROUP_ID]], $this->datasets->serviceGroupLinks);
        self::assertSame('3', $this->datasets->filters[$leftFilterId]['resourceIds']);
        self::assertArrayHasKey($leftDatasetId, $this->datasets->datasets);
    }

    public function testAKeptRuleAlreadyGivingTheGroupIsLeftAsStored(): void
    {
        // the rule gives the group through an older dataset, though its highest one also has a service group filter
        $olderDatasetId = $this->datasets->seedDataset(self::RULE_ID, 'dataset_for_rule_5_1');
        $olderFilterId = $this->datasets->seedFilter($olderDatasetId, 'servicegroup', '7');
        $datasetId = $this->datasets->seedDataset(self::RULE_ID, 'dataset_for_rule_5_2');
        $filterId = $this->datasets->seedFilter($datasetId, 'servicegroup', '3');
        $this->datasets->serviceGroupLinks = [[$olderDatasetId, self::GROUP_ID]];

        $this->link([self::RULE_ID, self::OTHER_RULE_ID]);

        self::assertSame('7', $this->datasets->filters[$olderFilterId]['resourceIds']);
        self::assertSame('3', $this->datasets->filters[$filterId]['resourceIds']);
        self::assertSame([$olderDatasetId, self::GROUP_ID], $this->datasets->serviceGroupLinks[0]);
        self::assertNotContains([$datasetId, self::GROUP_ID], $this->datasets->serviceGroupLinks);
    }

    public function testADatasetWhoseOnlyFilterListedTheGroupAloneIsDeleted(): void
    {
        $leftDatasetId = $this->datasets->seedDataset(self::OTHER_RULE_ID, 'dataset_for_rule_6_2');
        $this->datasets->seedFilter($leftDatasetId, 'servicegroup', '7,7');
        $otherDatasetId = $this->datasets->seedDataset(self::OTHER_RULE_ID, 'dataset_for_rule_6_1');
        $otherFilterId = $this->datasets->seedFilter($otherDatasetId, 'host', '2');
        $this->datasets->serviceGroupLinks = [[$leftDatasetId, self::GROUP_ID]];

        $this->link([]);

        self::assertSame([$otherDatasetId], array_keys($this->datasets->datasets));
        self::assertSame([$otherFilterId], array_keys($this->datasets->filters));
        self::assertSame([], $this->datasets->serviceGroupLinks);
    }

    public function testAFilterListingTheGroupAloneBesideOtherFiltersOfItsDatasetIsLeftAsStored(): void
    {
        $leftDatasetId = $this->datasets->seedDataset(self::OTHER_RULE_ID, 'dataset_for_rule_6_1');
        $hostFilterId = $this->datasets->seedFilter($leftDatasetId, 'host', '2');
        $filterId = $this->datasets->seedFilter($leftDatasetId, 'servicegroup', '7');
        $filtersBefore = $this->datasets->filters;

        $this->link([]);

        self::assertSame($filtersBefore, $this->datasets->filters);
        self::assertArrayHasKey($leftDatasetId, $this->datasets->datasets);
        self::assertSame('2', $this->datasets->filters[$hostFilterId]['resourceIds']);
        self::assertSame('7', $this->datasets->filters[$filterId]['resourceIds']);
    }

    #[DataProvider('provideNarrowedServiceGroupFilters')]
    public function testAFilterOfARuleLeftWithAFilterUnderItIsLeftAsStored(string $childType): void
    {
        $leftDatasetId = $this->datasets->seedDataset(self::OTHER_RULE_ID, 'dataset_for_rule_6_1');
        $filterId = $this->datasets->seedFilter($leftDatasetId, 'servicegroup', '3,7');
        $this->datasets->seedFilter($leftDatasetId, $childType, '10', parentId: $filterId);
        $aloneDatasetId = $this->datasets->seedDataset(self::OTHER_RULE_ID, 'dataset_for_rule_6_2');
        $aloneFilterId = $this->datasets->seedFilter($aloneDatasetId, 'servicegroup', '7');
        $this->datasets->seedFilter($aloneDatasetId, $childType, '10', parentId: $aloneFilterId);
        $filtersBefore = $this->datasets->filters;

        $this->link([self::RULE_ID]);

        self::assertSame('3,7', $this->datasets->filters[$filterId]['resourceIds']);
        self::assertSame('7', $this->datasets->filters[$aloneFilterId]['resourceIds']);
        self::assertArrayHasKey($leftDatasetId, $this->datasets->datasets);
        self::assertArrayHasKey($aloneDatasetId, $this->datasets->datasets);
        self::assertSame(array_keys($filtersBefore), array_intersect(array_keys($filtersBefore), array_keys($this->datasets->filters)));
    }

    public function testTheGroupLeavesAFilterFromItsListAsStoredNowNotAsFirstRead(): void
    {
        // a concurrent request removed group 9 after the unlocked read of the filters
        $leftDatasetId = $this->datasets->seedDataset(self::OTHER_RULE_ID, 'dataset_for_rule_6_1');
        $filterId = $this->datasets->seedFilter($leftDatasetId, 'servicegroup', '3,7');
        $this->datasets->snapshotResourceIds[$filterId] = '3,7,9';

        $this->link([self::RULE_ID]);

        self::assertSame('3', $this->datasets->filters[$filterId]['resourceIds']);
    }

    public function testAFilterNoLongerListingTheGroupSinceTheFirstReadIsLeftAlone(): void
    {
        $leftDatasetId = $this->datasets->seedDataset(self::OTHER_RULE_ID, 'dataset_for_rule_6_1');
        $filterId = $this->datasets->seedFilter($leftDatasetId, 'servicegroup', '3');
        $this->datasets->snapshotResourceIds[$filterId] = '3,7';

        $this->link([self::RULE_ID]);

        self::assertSame('3', $this->datasets->filters[$filterId]['resourceIds']);
        self::assertArrayHasKey($leftDatasetId, $this->datasets->datasets);
    }

    #[DataProvider('provideEveryServiceGroupLists')]
    public function testAFilterGrantingEveryServiceGroupOfARuleLeftIsLeftAsStored(?string $stored): void
    {
        $leftDatasetId = $this->datasets->seedDataset(self::OTHER_RULE_ID, 'dataset_for_rule_6_1');
        $filterId = $this->datasets->seedFilter($leftDatasetId, 'servicegroup', $stored);

        $this->link([]);

        self::assertSame($stored, $this->datasets->filters[$filterId]['resourceIds']);
        self::assertArrayHasKey($leftDatasetId, $this->datasets->datasets);
    }

    public function testTheGroupJoinsTheServiceGroupFilterOfTheRulesHighestDatasetHoldingOne(): void
    {
        $olderDatasetId = $this->datasets->seedDataset(self::RULE_ID, 'dataset_for_rule_5_1');
        $olderFilterId = $this->datasets->seedFilter($olderDatasetId, 'servicegroup', '3');
        $datasetId = $this->datasets->seedDataset(self::RULE_ID, 'dataset_for_rule_5_2');
        $this->datasets->seedFilter($datasetId, 'hostgroup', '1');
        $filterId = $this->datasets->seedFilter($datasetId, 'servicegroup', '4,4');
        $newerDatasetId = $this->datasets->seedDataset(self::RULE_ID, 'dataset_for_rule_5_3');
        $hostFilterId = $this->datasets->seedFilter($newerDatasetId, 'host', '2');
        $datasetCount = \count($this->datasets->datasets);

        $this->link([self::RULE_ID]);

        self::assertSame([[$datasetId, self::GROUP_ID]], $this->datasets->serviceGroupLinks);
        self::assertSame('4,7', $this->datasets->filters[$filterId]['resourceIds']);
        self::assertSame('3', $this->datasets->filters[$olderFilterId]['resourceIds']);
        self::assertSame('2', $this->datasets->filters[$hostFilterId]['resourceIds']);
        self::assertCount($datasetCount, $this->datasets->datasets);
    }

    /**
     * @return iterable<string, array{?string}>
     */
    public static function provideEveryServiceGroupLists(): iterable
    {
        yield 'empty' => [''];

        yield 'unset' => [null];
    }

    #[DataProvider('provideEveryServiceGroupLists')]
    public function testAFilterGrantingEveryServiceGroupIsLinkedToANewGroupButLeftAsStored(?string $stored): void
    {
        $datasetId = $this->datasets->seedDataset(self::RULE_ID, 'dataset_for_rule_5_1');
        $filterId = $this->datasets->seedFilter($datasetId, 'servicegroup', $stored);

        (new ServiceGroupRulesLinker($this->datasets, isCloudPlatform: true))->linkNewGroup(
            new ServiceGroupId(self::GROUP_ID),
            new Collection([new AccessGroupId(self::RULE_ID)], AccessGroupId::class),
        );

        self::assertSame([[$datasetId, self::GROUP_ID]], $this->datasets->serviceGroupLinks);
        self::assertSame($stored, $this->datasets->filters[$filterId]['resourceIds']);
        self::assertCount(1, $this->datasets->datasets);
    }

    #[DataProvider('provideEveryServiceGroupLists')]
    public function testAKeptRuleGrantingEveryServiceGroupIsLeftAsStored(?string $stored): void
    {
        $datasetId = $this->datasets->seedDataset(self::RULE_ID, 'dataset_for_rule_5_1');
        $filterId = $this->datasets->seedFilter($datasetId, 'servicegroup', $stored);
        $this->datasets->serviceGroupLinks = [[$datasetId, self::GROUP_ID]];

        $this->link([self::RULE_ID]);

        self::assertSame([[$datasetId, self::GROUP_ID]], $this->datasets->serviceGroupLinks);
        self::assertSame($stored, $this->datasets->filters[$filterId]['resourceIds']);
        self::assertCount(1, $this->datasets->datasets);
    }

    public function testAFilterOnServiceGroupsAtAChildLevelCountsToo(): void
    {
        $datasetId = $this->datasets->seedDataset(self::RULE_ID, 'dataset_for_rule_5_1');
        $parentFilterId = $this->datasets->seedFilter($datasetId, 'hostgroup', '1');
        $filterId = $this->datasets->seedFilter($datasetId, 'servicegroup', '3', parentId: $parentFilterId);

        $this->link([self::RULE_ID]);

        self::assertSame('3,7', $this->datasets->filters[$filterId]['resourceIds']);
        self::assertSame([[$datasetId, self::GROUP_ID]], $this->datasets->serviceGroupLinks);
    }

    /**
     * @return iterable<string, array{string, ?string}>
     */
    public static function provideNarrowedServiceGroupFilters(): iterable
    {
        yield 'narrowed to services' => ['service', '3'];

        yield 'every service group narrowed to services' => ['service', ''];

        yield 'narrowed to service categories' => ['service_category', '3'];
    }

    #[DataProvider('provideNarrowedServiceGroupFilters')]
    public function testAServiceGroupFilterWithAFilterUnderItIsNotJoined(string $childType, ?string $stored): void
    {
        $datasetId = $this->datasets->seedDataset(self::RULE_ID, 'dataset_for_rule_5_1');
        $filterId = $this->datasets->seedFilter($datasetId, 'servicegroup', $stored);
        $this->datasets->seedFilter($datasetId, $childType, '10', parentId: $filterId);

        $this->link([self::RULE_ID]);

        $newDatasetId = $datasetId + 1;
        self::assertSame($stored, $this->datasets->filters[$filterId]['resourceIds']);
        self::assertSame([[$newDatasetId, self::GROUP_ID]], $this->datasets->serviceGroupLinks);
        self::assertSame(['name' => 'dataset_for_rule_5_2', 'ruleId' => self::RULE_ID], $this->datasets->datasets[$newDatasetId] ?? null);
    }

    public function testTheGroupJoinsAnOlderServiceGroupFilterWhenTheHighestOneHasAFilterUnderIt(): void
    {
        $olderDatasetId = $this->datasets->seedDataset(self::RULE_ID, 'dataset_for_rule_5_1');
        $olderFilterId = $this->datasets->seedFilter($olderDatasetId, 'servicegroup', '4');
        $datasetId = $this->datasets->seedDataset(self::RULE_ID, 'dataset_for_rule_5_2');
        $filterId = $this->datasets->seedFilter($datasetId, 'servicegroup', '3');
        $this->datasets->seedFilter($datasetId, 'service', '10', parentId: $filterId);

        $this->link([self::RULE_ID]);

        self::assertSame([[$olderDatasetId, self::GROUP_ID]], $this->datasets->serviceGroupLinks);
        self::assertSame('4,7', $this->datasets->filters[$olderFilterId]['resourceIds']);
        self::assertSame('3', $this->datasets->filters[$filterId]['resourceIds']);
        self::assertCount(2, $this->datasets->datasets);
    }

    /**
     * @return iterable<string, array{?string, string}>
     */
    public static function provideHighestDatasetNames(): iterable
    {
        yield 'numbered' => ['dataset_for_rule_5_4', 'dataset_for_rule_5_5'];

        yield 'numbered inside a longer name' => ['copy of dataset_for_rule_12_9 (old)', 'dataset_for_rule_5_10'];

        yield 'not numbered' => ['Web servers', 'dataset_for_rule_5_1'];

        yield 'unnamed' => [null, 'dataset_for_rule_5_1'];
    }

    #[DataProvider('provideHighestDatasetNames')]
    public function testARuleWithoutServiceGroupFilterGetsADatasetNumberedAfterItsHighestOne(?string $highestName, string $expectedName): void
    {
        $olderDatasetId = $this->datasets->seedDataset(self::RULE_ID, 'dataset_for_rule_5_40');
        $this->datasets->seedFilter($olderDatasetId, 'host', '1');
        $highestDatasetId = $this->datasets->seedDataset(self::RULE_ID, $highestName);
        $this->datasets->seedFilter($highestDatasetId, 'hostgroup', '2');

        $this->link([self::RULE_ID]);

        $newDatasetId = $highestDatasetId + 1;
        self::assertSame(['name' => $expectedName, 'ruleId' => self::RULE_ID], $this->datasets->datasets[$newDatasetId] ?? null);
        self::assertSame([[$newDatasetId, self::GROUP_ID]], $this->datasets->serviceGroupLinks);
        self::assertSame(
            [['datasetId' => $newDatasetId, 'ruleId' => self::RULE_ID, 'type' => 'servicegroup', 'resourceIds' => '7', 'parentId' => null]],
            array_values(array_filter($this->datasets->filters, static fn (array $filter): bool => $filter['datasetId'] === $newDatasetId)),
        );
    }

    public function testARuleWithoutAnyFilterGetsItsFirstDataset(): void
    {
        $this->link([self::RULE_ID]);

        self::assertSame([['name' => 'dataset_for_rule_5_1', 'ruleId' => self::RULE_ID]], array_values($this->datasets->datasets));
        self::assertCount(1, $this->datasets->serviceGroupLinks);
    }

    public function testEachRuleIsHandledOnItsOwnAndOnce(): void
    {
        $datasetId = $this->datasets->seedDataset(self::RULE_ID, 'dataset_for_rule_5_1');
        $filterId = $this->datasets->seedFilter($datasetId, 'servicegroup', '3');

        $this->link([self::RULE_ID, self::OTHER_RULE_ID, self::RULE_ID]);

        $newDatasetId = $datasetId + 1;
        self::assertSame([[$datasetId, self::GROUP_ID], [$newDatasetId, self::GROUP_ID]], $this->datasets->serviceGroupLinks);
        self::assertSame('3,7', $this->datasets->filters[$filterId]['resourceIds']);
        self::assertSame(['name' => 'dataset_for_rule_6_1', 'ruleId' => self::OTHER_RULE_ID], $this->datasets->datasets[$newDatasetId]);
        self::assertCount(2, $this->datasets->datasets);
    }

    public function testNoRuleDetachesTheGroupFromEveryRule(): void
    {
        $datasetId = $this->datasets->seedDataset(self::RULE_ID, 'dataset_for_rule_5_1');
        $filterId = $this->datasets->seedFilter($datasetId, 'servicegroup', '3,7');
        $this->datasets->serviceGroupLinks = [[$datasetId, self::GROUP_ID]];

        $this->link([]);

        self::assertSame([], $this->datasets->serviceGroupLinks);
        self::assertSame('3', $this->datasets->filters[$filterId]['resourceIds']);
        self::assertCount(1, $this->datasets->datasets);
    }

    public function testANewGroupJoinsItsRulesWithoutReadingTheOtherRulesFilters(): void
    {
        $datasetId = $this->datasets->seedDataset(self::RULE_ID, 'dataset_for_rule_5_1');
        $filterId = $this->datasets->seedFilter($datasetId, 'servicegroup', '3');

        (new ServiceGroupRulesLinker($this->datasets, isCloudPlatform: true))->linkNewGroup(
            new ServiceGroupId(self::GROUP_ID),
            new Collection([new AccessGroupId(self::RULE_ID), new AccessGroupId(self::RULE_ID)], AccessGroupId::class),
        );

        self::assertSame(0, $this->datasets->serviceGroupFilterReads);
        self::assertSame([[$datasetId, self::GROUP_ID]], $this->datasets->serviceGroupLinks);
        self::assertSame('3,' . self::GROUP_ID, $this->datasets->filters[$filterId]['resourceIds']);
    }

    public function testOnPremiseANewGroupJoinsNothing(): void
    {
        (new ServiceGroupRulesLinker($this->datasets, isCloudPlatform: false))->linkNewGroup(
            new ServiceGroupId(self::GROUP_ID),
            new Collection([new AccessGroupId(self::RULE_ID)], AccessGroupId::class),
        );

        self::assertSame([[], [], []], [$this->datasets->datasets, $this->datasets->filters, $this->datasets->serviceGroupLinks]);
    }

    /**
     * @param list<int> $ruleIds
     */
    private function link(array $ruleIds, bool $isCloudPlatform = true): void
    {
        (new ServiceGroupRulesLinker($this->datasets, $isCloudPlatform))->link(
            new ServiceGroupId(self::GROUP_ID),
            new Collection(array_map(static fn (int $id): AccessGroupId => new AccessGroupId($id), $ruleIds), AccessGroupId::class),
        );
    }
}
