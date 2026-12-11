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
     * The group leaves every dataset, then joins, for each rule, the service group filter of the rule's highest
     * dataset holding one, or a new dataset of its own. Its id stays in the filters of the rules it leaves, and is
     * not added to a filter granting every service group.
     *
     * @param Collection<AccessGroupId> $ruleIds
     */
    public function link(ServiceGroupId $serviceGroupId, Collection $ruleIds): void
    {
        if (! $this->isCloudPlatform) {
            return;
        }

        $this->datasetRepository->unlinkServiceGroup($serviceGroupId);

        foreach ($this->distinct($ruleIds) as $ruleId) {
            $filters = array_values($this->datasetRepository->findFiltersByRule($ruleId)->toArray());
            $serviceGroupFilter = array_find($filters, static fn (DatasetFilter $filter): bool => $filter->isOnServiceGroups());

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
