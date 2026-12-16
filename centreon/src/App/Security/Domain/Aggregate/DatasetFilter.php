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

namespace App\Security\Domain\Aggregate;

/**
 * A filter of a Cloud dataset: the resources of one type a resource access rule grants through that dataset.
 * Its resource ids are stored as a comma-separated list. The filters of a dataset form a hierarchy: a filter under
 * another narrows the resources of its parent.
 */
final readonly class DatasetFilter
{
    public const string SERVICE_GROUP_TYPE = 'servicegroup';

    public function __construct(
        public DatasetFilterId $id,
        public DatasetId $datasetId,
        public ?string $datasetName,
        public AccessGroupId $ruleId,
        public ?string $type,
        public ?string $resourceIds,
        public ?DatasetFilterId $parentId,
    ) {
    }

    public function isOnServiceGroups(): bool
    {
        return $this->type === self::SERVICE_GROUP_TYPE;
    }

    public function isUnder(self $filter): bool
    {
        return $this->parentId?->value === $filter->id->value;
    }

    /**
     * The stored list without its duplicate entries, plus the given id when no entry equals it numerically.
     * Null when the list is empty or unset: the filter grants every resource of its type and stays as stored.
     */
    public function resourceIdsWith(int $resourceId): ?string
    {
        if ($this->grantsEveryResource()) {
            return null;
        }

        $entries = $this->distinctEntries();
        if (! $this->lists($resourceId)) {
            $entries[] = (string) $resourceId;
        }

        return implode(',', $entries);
    }

    /**
     * Whether an entry of the stored list equals the given id numerically. A filter granting every resource of its
     * type lists none.
     */
    public function lists(int $resourceId): bool
    {
        if ($this->grantsEveryResource()) {
            return false;
        }

        return array_any($this->distinctEntries(), static fn (string $entry): bool => self::isEntryOf($entry, $resourceId));
    }

    /**
     * The stored list without its duplicate entries and without the entries equal to the given id numerically: an
     * empty string when none is left. Never call it on a filter granting every resource, whose empty list means all.
     */
    public function resourceIdsWithout(int $resourceId): string
    {
        return implode(',', array_filter(
            $this->distinctEntries(),
            static fn (string $entry): bool => ! self::isEntryOf($entry, $resourceId),
        ));
    }

    private function grantsEveryResource(): bool
    {
        return ($this->resourceIds ?? '') === '';
    }

    /**
     * @return list<string>
     */
    private function distinctEntries(): array
    {
        return array_values(array_unique(explode(',', $this->resourceIds ?? '')));
    }

    private static function isEntryOf(string $entry, int $resourceId): bool
    {
        return is_numeric($entry) && (float) $entry === (float) $resourceId;
    }
}
