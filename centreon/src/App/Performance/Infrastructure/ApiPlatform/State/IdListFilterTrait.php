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

namespace App\Performance\Infrastructure\ApiPlatform\State;

use App\Performance\Domain\Repository\Criteria\MetricCatalogCriteria;
use App\Shared\Infrastructure\ApiPlatform\State\FilterAwareProviderTrait;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

/**
 * Reads a "?<name>[in][]=1&<name>[in][]=2" filter as a list of positive integers.
 */
trait IdListFilterTrait
{
    use FilterAwareProviderTrait;

    /**
     * @return list<int> empty when the filter is absent
     */
    private function handleIdListFilter(mixed $value, string $filterName): array
    {
        $values = $this->handleOperatorFilter($value, $filterName, ['in'])['in'] ?? [];
        if (count($values) > MetricCatalogCriteria::MAX_IDS_PER_FILTER) {
            throw new BadRequestHttpException(
                sprintf('The "%s" filter accepts at most %d ids.', $filterName, MetricCatalogCriteria::MAX_IDS_PER_FILTER)
            );
        }

        $ids = [];
        foreach ($values as $id) {
            // within a signed INT, the type of the id columns: a larger id cannot exist
            if (preg_match('/^[1-9]\d{0,9}$/', (string) $id) !== 1 || (int) $id > 2147483647) {
                throw new BadRequestHttpException(sprintf('The "%s" filter must list positive integers.', $filterName));
            }
            $ids[] = (int) $id;
        }

        return $ids;
    }
}
