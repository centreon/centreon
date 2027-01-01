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

namespace Tests\App\Security\Infrastructure\Double;

use App\MonitoringConfiguration\Domain\Aggregate\ServiceGroup\ServiceGroupId;
use App\Security\Domain\Aggregate\AccessGroupId;
use App\Security\Domain\Aggregate\DatasetFilter;
use App\Security\Domain\Aggregate\DatasetFilterId;
use App\Security\Domain\Aggregate\DatasetId;
use App\Security\Domain\Repository\DatasetRepository;
use App\Shared\Domain\Collection;

final class FakeDatasetRepository implements DatasetRepository
{
    /** @var array<int, array{name: ?string, ruleId: int}> by dataset id */
    public array $datasets = [];

    /** @var array<int, array{datasetId: int, ruleId: int, type: ?string, resourceIds: ?string, parentId: ?int}> by filter id */
    public array $filters = [];

    /** @var list<array{int, int}> (dataset id, service group id) pairs, in insertion order */
    public array $serviceGroupLinks = [];

    /**
     * @var array<int, ?string> filter id => the resource ids findServiceGroupFilters() reads instead of the stored ones,
     *                          as an unlocked read from a snapshot older than a concurrent commit would
     */
    public array $snapshotResourceIds = [];

    /** How many times findServiceGroupFilters() was called */
    public int $serviceGroupFilterReads = 0;

    public function seedDataset(int $ruleId, ?string $name): int
    {
        $datasetId = $this->datasets === [] ? 100 : max(array_keys($this->datasets)) + 1;
        $this->datasets[$datasetId] = ['name' => $name, 'ruleId' => $ruleId];

        return $datasetId;
    }

    public function seedFilter(int $datasetId, ?string $type, ?string $resourceIds, ?int $parentId = null): int
    {
        $filterId = $this->filters === [] ? 500 : max(array_keys($this->filters)) + 1;
        $this->filters[$filterId] = [
            'datasetId' => $datasetId,
            'ruleId' => $this->datasets[$datasetId]['ruleId'],
            'type' => $type,
            'resourceIds' => $resourceIds,
            'parentId' => $parentId,
        ];

        return $filterId;
    }

    public function unlinkServiceGroup(ServiceGroupId $serviceGroupId): void
    {
        $this->serviceGroupLinks = array_values(array_filter(
            $this->serviceGroupLinks,
            static fn (array $link): bool => $link[1] !== $serviceGroupId->value,
        ));
    }

    public function unlinkServiceGroupExceptFromRules(ServiceGroupId $serviceGroupId, Collection $keptRuleIds): void
    {
        $keptIds = array_map(static fn (AccessGroupId $id): int => $id->value, $keptRuleIds->toArray());
        $this->serviceGroupLinks = array_values(array_filter(
            $this->serviceGroupLinks,
            fn (array $link): bool => $link[1] !== $serviceGroupId->value
                || in_array($this->datasets[$link[0]]['ruleId'] ?? null, $keptIds, true),
        ));
    }

    public function findFiltersByRule(AccessGroupId $ruleId): Collection
    {
        $filters = array_filter($this->filters, static fn (array $filter): bool => $filter['ruleId'] === $ruleId->value);
        uksort(
            $filters,
            static fn (int $left, int $right): int => [$filters[$right]['datasetId'], $left] <=> [$filters[$left]['datasetId'], $right],
        );

        return $this->toFilters($filters);
    }

    public function findServiceGroupFilters(): Collection
    {
        ++$this->serviceGroupFilterReads;
        $filters = array_filter($this->filters, static fn (array $filter): bool => $filter['type'] === DatasetFilter::SERVICE_GROUP_TYPE);
        foreach ($this->snapshotResourceIds as $filterId => $resourceIds) {
            if (isset($filters[$filterId])) {
                $filters[$filterId]['resourceIds'] = $resourceIds;
            }
        }
        ksort($filters);

        return $this->toFilters($filters);
    }

    public function linkServiceGroup(DatasetId $datasetId, ServiceGroupId $serviceGroupId): void
    {
        if (! in_array([$datasetId->value, $serviceGroupId->value], $this->serviceGroupLinks, true)) {
            $this->serviceGroupLinks[] = [$datasetId->value, $serviceGroupId->value];
        }
    }

    public function updateFilterResourceIds(DatasetFilterId $filterId, string $resourceIds): void
    {
        $this->filters[$filterId->value]['resourceIds'] = $resourceIds;
    }

    public function addServiceGroupDataset(AccessGroupId $ruleId, string $name, ServiceGroupId $serviceGroupId): DatasetId
    {
        $datasetId = $this->seedDataset($ruleId->value, $name);
        $this->seedFilter($datasetId, DatasetFilter::SERVICE_GROUP_TYPE, (string) $serviceGroupId->value);
        $this->linkServiceGroup(new DatasetId($datasetId), $serviceGroupId);

        return new DatasetId($datasetId);
    }

    public function deleteDataset(DatasetId $datasetId): void
    {
        unset($this->datasets[$datasetId->value]);
        $this->filters = array_filter($this->filters, static fn (array $filter): bool => $filter['datasetId'] !== $datasetId->value);
        $this->serviceGroupLinks = array_values(array_filter(
            $this->serviceGroupLinks,
            static fn (array $link): bool => $link[0] !== $datasetId->value,
        ));
    }

    /**
     * @param array<int, array{datasetId: int, ruleId: int, type: ?string, resourceIds: ?string, parentId: ?int}> $filters by filter id
     *
     * @return Collection<DatasetFilter>
     */
    private function toFilters(array $filters): Collection
    {
        $found = [];
        foreach ($filters as $filterId => $filter) {
            $found[] = new DatasetFilter(
                new DatasetFilterId($filterId),
                new DatasetId($filter['datasetId']),
                $this->datasets[$filter['datasetId']]['name'],
                new AccessGroupId($filter['ruleId']),
                $filter['type'],
                $filter['resourceIds'],
                $filter['parentId'] === null ? null : new DatasetFilterId($filter['parentId']),
            );
        }

        return new Collection($found, DatasetFilter::class);
    }
}
