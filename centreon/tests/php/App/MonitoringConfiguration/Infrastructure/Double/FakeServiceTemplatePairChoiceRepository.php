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

namespace Tests\App\MonitoringConfiguration\Infrastructure\Double;

use App\MonitoringConfiguration\Domain\Aggregate\ServiceGroup\ServiceTemplatePair;
use App\MonitoringConfiguration\Domain\Aggregate\ServiceTemplatePairChoice\ServiceTemplatePairChoice;
use App\MonitoringConfiguration\Domain\Repository\Criteria\ServiceTemplatePairChoiceCriteria;
use App\MonitoringConfiguration\Domain\Repository\ServiceTemplatePairChoiceRepository;
use App\Shared\Domain\Collection;

final class FakeServiceTemplatePairChoiceRepository implements ServiceTemplatePairChoiceRepository
{
    /** @var list<ServiceTemplatePairChoice> */
    public array $choices = [];

    public function findAll(ServiceTemplatePairChoiceCriteria $criteria): Collection
    {
        $pairs = $criteria->getPairs() instanceof Collection
            ? array_map(
                static fn (ServiceTemplatePair $pair): string => $pair->hostTemplateId->value . '-' . $pair->serviceTemplateId->value,
                $criteria->getPairs()->toArray(),
            )
            : null;

        return new Collection(
            array_values(array_filter(
                $this->choices,
                static fn (ServiceTemplatePairChoice $choice): bool => $pairs === null
                    || in_array($choice->hostTemplateId->value . '-' . $choice->serviceTemplateId->value, $pairs, true),
            )),
            ServiceTemplatePairChoice::class,
        );
    }

    public function countAll(ServiceTemplatePairChoiceCriteria $criteria): int
    {
        return count($this->findAll($criteria));
    }
}
