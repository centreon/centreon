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

namespace App\MonitoringConfiguration\Application\Service;

use App\MonitoringConfiguration\Domain\Aggregate\ServiceGroup\ServiceGroupId;
use App\Security\Domain\Aggregate\AccessGroupId;
use App\Security\Domain\Aggregate\DatasetFilter;
use App\Security\Domain\Repository\DatasetRepository;
use App\Shared\Domain\Collection;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Gives a service group to resource access rules through their datasets, on Cloud only.
 */
final readonly class ServiceGroupRulesLinker
{
    private const string DATASET_NUMBER_PATTERN = '/dataset_for_rule_\d+_(\d+)/';

    public function __construct(
        private DatasetRepository $datasetRepository,
        #[Autowire(env: 'bool:default::IS_CLOUD_PLATFORM')]
        private bool $isCloudPlatform = false,
    ) {
    }

    /**
     * The group leaves the datasets and the service group filters of the rules it is no longer given to, then joins,
     * for each rule that does not already give it, the service group filter of the rule's highest dataset holding one
     * with no filter under it, or a new dataset of its own. A rule already giving the group, through a filter listing
     * it or granting every service group, is left as stored: the change does not touch it. A filter with a filter
     * under it is never joined: its dataset may store only the links of the level under it (a service group filter
     * narrowed to services), and a link of the group would then grant all its services, beyond what the rule reads. A
     * filter granting every service group is never changed.
     *
     * @param Collection<AccessGroupId> $ruleIds
     */
    public function link(ServiceGroupId $serviceGroupId, Collection $ruleIds): void
    {
        if (! $this->isCloudPlatform) {
            return;
        }

        $ruleIds = $this->distinct($ruleIds);

        $this->datasetRepository->unlinkServiceGroupExceptFromRules($serviceGroupId, new Collection(array_values($ruleIds), AccessGroupId::class));
        $this->leaveRulesExcept($serviceGroupId, $ruleIds);
        $this->joinRules($serviceGroupId, $ruleIds, keepsTheRulesGivingIt: true);
    }

    /**
     * {@see link()} for a group just created: it is in no dataset nor filter yet, so there is nothing to leave, and
     * only the filters of the given rules are read.
     *
     * @param Collection<AccessGroupId> $ruleIds
     */
    public function linkNewGroup(ServiceGroupId $serviceGroupId, Collection $ruleIds): void
    {
        if (! $this->isCloudPlatform) {
            return;
        }

        $this->joinRules($serviceGroupId, $this->distinct($ruleIds));
    }

    /**
     * @param array<int, AccessGroupId> $ruleIds by rule id
     * @param bool $keepsTheRulesGivingIt whether a rule already giving the group is left as stored
     */
    private function joinRules(ServiceGroupId $serviceGroupId, array $ruleIds, bool $keepsTheRulesGivingIt = false): void
    {
        foreach ($ruleIds as $ruleId) {
            $filters = array_values($this->datasetRepository->findFiltersByRule($ruleId)->toArray());
            if ($keepsTheRulesGivingIt && $this->givesTheGroup($serviceGroupId, $filters)) {
                continue;
            }
            $serviceGroupFilter = array_find(
                $filters,
                static fn (DatasetFilter $filter): bool => $filter->isOnServiceGroups() && ! self::hasFilterUnder($filter, $filters),
            );

            if ($serviceGroupFilter === null) {
                $this->datasetRepository->addServiceGroupDataset($ruleId, $this->nextDatasetName($ruleId, $filters[0] ?? null), $serviceGroupId);

                continue;
            }

            $this->datasetRepository->linkServiceGroup($serviceGroupFilter->datasetId, $serviceGroupId);
            $resourceIds = $serviceGroupFilter->resourceIdsWith($serviceGroupId->value);
            if ($resourceIds !== null) {
                $this->datasetRepository->updateFilterResourceIds($serviceGroupFilter->id, $resourceIds);
            }
        }
    }

    /**
     * @param Collection<AccessGroupId> $ruleIds
     *
     * @return array<int, AccessGroupId>
     */
    private function distinct(Collection $ruleIds): array
    {
        $distinct = [];
        foreach ($ruleIds as $ruleId) {
            $distinct[$ruleId->value] ??= $ruleId;
        }

        return $distinct;
    }

    /**
     * Removes the group from the service group filters of the other rules, so that saving such a rule does not give
     * the group back. A filter with a filter under it does not give the group, only narrows the level under it, as
     * {@see joinRules()} has it: it is the rule's own choice and is left as stored. A filter left with no group would
     * grant them all: its dataset is deleted when the filter is its only one, and the filter is left as stored when it
     * is part of a hierarchy, which would change meaning without it.
     *
     * @param array<int, AccessGroupId> $keptRuleIds by rule id
     */
    private function leaveRulesExcept(ServiceGroupId $serviceGroupId, array $keptRuleIds): void
    {
        foreach ($this->datasetRepository->findServiceGroupFilters() as $candidate) {
            if (isset($keptRuleIds[$candidate->ruleId->value])) {
                continue;
            }
            if (! $candidate->lists($serviceGroupId->value)) {
                continue;
            }
            // The list above is read without lock: the locked read gives the filter as stored now, which a concurrent
            // change of the same filter may have rewritten or deleted since.
            $ruleFilters = array_values($this->datasetRepository->findFiltersByRule($candidate->ruleId)->toArray());
            $filter = array_find($ruleFilters, static fn (DatasetFilter $other): bool => $other->id->value === $candidate->id->value);
            if ($filter === null) {
                continue;
            }
            if (! $filter->lists($serviceGroupId->value)) {
                continue;
            }
            if (self::hasFilterUnder($filter, $ruleFilters)) {
                continue;
            }
            $resourceIds = $filter->resourceIdsWithout($serviceGroupId->value);
            if ($resourceIds !== '') {
                $this->datasetRepository->updateFilterResourceIds($filter->id, $resourceIds);
            } elseif ($this->isTheOnlyFilterOfItsDataset($filter, $ruleFilters)) {
                $this->datasetRepository->deleteDataset($filter->datasetId);
            }
        }
    }

    /**
     * Whether a service group filter with no filter under it lists the group or grants every service group.
     *
     * @param list<DatasetFilter> $filters the rule's filters
     */
    private function givesTheGroup(ServiceGroupId $serviceGroupId, array $filters): bool
    {
        return array_any(
            $filters,
            static fn (DatasetFilter $filter): bool => $filter->isOnServiceGroups()
                && ! self::hasFilterUnder($filter, $filters)
                && ($filter->lists($serviceGroupId->value) || $filter->resourceIdsWith($serviceGroupId->value) === null),
        );
    }

    /**
     * @param list<DatasetFilter> $filters
     */
    private static function hasFilterUnder(DatasetFilter $filter, array $filters): bool
    {
        return array_any($filters, static fn (DatasetFilter $other): bool => $other->isUnder($filter));
    }

    /**
     * @param list<DatasetFilter> $ruleFilters
     */
    private function isTheOnlyFilterOfItsDataset(DatasetFilter $filter, array $ruleFilters): bool
    {
        $datasetFilters = array_filter(
            $ruleFilters,
            static fn (DatasetFilter $other): bool => $other->datasetId->value === $filter->datasetId->value,
        );

        return \count($datasetFilters) === 1;
    }

    /**
     * One past the number in the name of the rule's highest dataset, or 1 when that name carries none.
     */
    private function nextDatasetName(AccessGroupId $ruleId, ?DatasetFilter $highestFilter): string
    {
        $number = 0;
        if ($highestFilter?->datasetName !== null && preg_match(self::DATASET_NUMBER_PATTERN, $highestFilter->datasetName, $matches) === 1) {
            $number = (int) $matches[1];
        }

        return sprintf('dataset_for_rule_%d_%d', $ruleId->value, $number + 1);
    }
}
