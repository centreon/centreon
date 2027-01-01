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

namespace App\Security\Domain\Repository;

use App\MonitoringConfiguration\Domain\Aggregate\ServiceGroup\ServiceGroupId;
use App\Security\Domain\Aggregate\AccessGroupId;
use App\Security\Domain\Aggregate\DatasetFilter;
use App\Security\Domain\Aggregate\DatasetFilterId;
use App\Security\Domain\Aggregate\DatasetId;
use App\Shared\Domain\Collection;

/**
 * The Cloud datasets: the ACL resources through which a resource access rule grants resources, described by their filters.
 */
interface DatasetRepository
{
    /**
     * Removes the service group from every ACL resource, dataset or not, and flags those resources for the ACL
     * computation.
     */
    public function unlinkServiceGroup(ServiceGroupId $serviceGroupId): void;

    /**
     * {@see unlinkServiceGroup()}, except from the datasets of the given rules, which keep their link.
     *
     * @param Collection<AccessGroupId> $keptRuleIds
     */
    public function unlinkServiceGroupExceptFromRules(ServiceGroupId $serviceGroupId, Collection $keptRuleIds): void;

    /**
     * The filters the rule holds, each with its dataset, highest dataset id first, locked until the transaction ends.
     *
     * @return Collection<DatasetFilter>
     */
    public function findFiltersByRule(AccessGroupId $ruleId): Collection;

    /**
     * The service group filters of every rule, each with its dataset.
     *
     * @return Collection<DatasetFilter>
     */
    public function findServiceGroupFilters(): Collection;

    /**
     * Links the service group to the dataset, unless it already is, and flags the dataset for the ACL computation.
     */
    public function linkServiceGroup(DatasetId $datasetId, ServiceGroupId $serviceGroupId): void;

    public function updateFilterResourceIds(DatasetFilterId $filterId, string $resourceIds): void;

    /**
     * Creates an enabled dataset of the rule, flagged for the ACL computation, that holds the service group alone
     * through a service group filter, and no image folder.
     */
    public function addServiceGroupDataset(AccessGroupId $ruleId, string $name, ServiceGroupId $serviceGroupId): DatasetId;

    /**
     * Deletes the dataset with its filters and its links to the rule and to resources, and flags its rule for the ACL
     * computation.
     */
    public function deleteDataset(DatasetId $datasetId): void;
}
