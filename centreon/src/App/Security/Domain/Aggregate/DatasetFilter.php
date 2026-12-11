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
 * Its resource ids are stored as a comma-separated list.
 */
final readonly class DatasetFilter
{
    public const string SERVICE_GROUP_TYPE = 'servicegroup';

    public function __construct(
        public DatasetFilterId $id,
        public DatasetId $datasetId,
        public ?string $datasetName,
        public ?string $type,
        public ?string $resourceIds,
    ) {
    }

    public function isOnServiceGroups(): bool
    {
        return $this->type === self::SERVICE_GROUP_TYPE;
    }

    /**
     * The stored list without its duplicate entries, plus the given id when no entry equals it numerically.
     * Null when the list is empty or unset: the filter grants every resource of its type and stays as stored.
     */
    public function resourceIdsWith(int $resourceId): ?string
    {
        if (($this->resourceIds ?? '') === '') {
            return null;
        }

        $entries = array_values(array_unique(explode(',', $this->resourceIds ?? '')));

        foreach ($entries as $entry) {
            if (is_numeric($entry) && (float) $entry === (float) $resourceId) {
                return implode(',', $entries);
            }
        }

        $entries[] = (string) $resourceId;

        return implode(',', $entries);
    }
}
